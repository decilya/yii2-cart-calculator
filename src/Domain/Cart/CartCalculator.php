<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Cart;

use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Config\Settings;
use Dancecolor\Cart\Domain\Contract\CatalogRepository;
use Dancecolor\Cart\Domain\Contract\DiscountResolver;
use Dancecolor\Cart\Domain\Contract\PromoCodeRepository;
use Dancecolor\Cart\Domain\Discount\DiscountComposition;
use Dancecolor\Cart\Domain\Exception\DomainException;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Domain\Money\RoundingPolicy;
use Dancecolor\Cart\Domain\PromoCode\PromoCode;
use Psr\Clock\ClockInterface;
use DateTimeImmutable;
use LogicException;

/**
 * Расчёт корзины: итоговый доменный сервис.
 *
 * Без состояния: все зависимости приходят через конструктор, в полях
 * ничего не копится. На один запрос — один вызов `calculate`, который
 * возвращает готовый `CartCalculation`. Пустая корзина до сервиса не
 * доходит: её отсекает форма запроса правилом required.
 *
 * Порядок расчёта:
 * 1. `resolvePromoCode` — ищет промокод и проверяет срок действия;
 * 2. цикл по строкам: композиция скидок (5% зарегистрированного +
 *    максимум категорийная + промокод) с потолком 100, затем одно
 *    округление итога строки до рубля по правилу половины вверх;
 *    попутно копятся база, итог товаров и суммы по юрлицам;
 * 3. `assertPromoMinTotal` — минимальная сумма промокода по итогу строк;
 * 4. подарок отдельной строкой с нулевым итогом от порога;
 * 5. цена доставки: стандартная бесплатна от порога, экспресс платная всегда;
 * 6. разбивка на платежи: доставка целиком на юрлицо с большей суммой
 *    товаров, при равенстве — на лексикографически меньший id.
 *
 * Доменные исключения долетают до ErrorHandler, где превращаются в 422.
 */
final class CartCalculator
{
    /**
     * @var CatalogRepository репозиторий товаров и категорий
     */
    private CatalogRepository $catalogRepository;

    /**
     * @var PromoCodeRepository репозиторий промокодов
     */
    private PromoCodeRepository $promoCodeRepository;

    /**
     * @var Settings пороги и проценты магазина
     */
    private Settings $settings;

    /**
     * @var DiscountResolver политика категорийных скидок
     */
    private DiscountResolver $discountResolver;

    /**
     * @var RoundingPolicy политика округления итогов строк
     */
    private RoundingPolicy $roundingPolicy;

    /**
     * @var ClockInterface часы магазина для проверки активности промокода
     */
    private ClockInterface $clock;

    /**
     * Собирает калькулятор со всеми зависимостями.
     *
     * @param CatalogRepository $catalogRepository репозиторий каталога
     * @param PromoCodeRepository $promoCodeRepository репозиторий промокодов
     * @param Settings $settings пороги и проценты
     * @param DiscountResolver $discountResolver политика категорийных скидок
     * @param RoundingPolicy $roundingPolicy политика округления
     * @param ClockInterface $clock часы магазина
     */
    public function __construct(
        CatalogRepository $catalogRepository,
        PromoCodeRepository $promoCodeRepository,
        Settings $settings,
        DiscountResolver $discountResolver,
        RoundingPolicy $roundingPolicy,
        ClockInterface $clock
    ) {
        $this->catalogRepository = $catalogRepository;
        $this->promoCodeRepository = $promoCodeRepository;
        $this->settings = $settings;
        $this->discountResolver = $discountResolver;
        $this->roundingPolicy = $roundingPolicy;
        $this->clock = $clock;
    }

    /**
     * Считает корзину по входной команде.
     *
     * @param CalculateCartCommand $command команда расчёта
     *
     * @return CartCalculation посчитанная корзина
     *
     * @throws DomainException если товар или промокод не найдены либо правило нарушено
     */
    public function calculate(CalculateCartCommand $command): CartCalculation
    {
        // Момент проверки берётся один раз на весь расчёт корзины,
        // чтобы промокод и акции проверялись одним и тем же моментом.
        $now = $this->clock->now();
        $resolvedPromoCode = $this->resolvePromoCode($command->promoCode, $now);
        $promotions = $this->catalogRepository->findAllPromotions();
        $registeredDiscount = $command->registered ? $this->settings->registeredDiscount : Percent::zero();
        $promoPercent = $resolvedPromoCode?->percent;

        $composition = new DiscountComposition();
        $baseTotal = Money::zero();
        $goodsTotal = Money::zero();
        $entityTotals = [];
        $lineResults = [];

        foreach ($command->lines as $cartLine) {
            $catalogItem = $this->catalogRepository->findBySku($cartLine->sku);
            if ($catalogItem === null) {
                throw new DomainException(
                    'Товар не найден в каталоге: ' . $cartLine->sku->value,
                    DomainException::CATALOG_ITEM_NOT_FOUND
                );
            }

            $base = $catalogItem->price->multiplyByQuantity((string)$cartLine->quantity);
            $categoryPercent = $this->discountResolver->resolveForItem($catalogItem, $promotions, $now);
            $linePercent = $composition->compose($registeredDiscount, $categoryPercent, $promoPercent);

            $discount = $base->multiplyByPercent($linePercent);
            $total = $this->roundingPolicy->round($base->subtract($discount));

            $lineResults[] = new CartLineResult(
                sku: $cartLine->sku,
                title: $catalogItem->title,
                unitPrice: $catalogItem->price,
                quantity: $cartLine->quantity,
                base: $base,
                discountPercent: $linePercent,
                discount: $discount,
                total: $total,
                isGift: false
            );

            $baseTotal = $baseTotal->add($base);
            $goodsTotal = $goodsTotal->add($total);

            $entityKey = $catalogItem->legalEntityId->value;
            $entityTotals[$entityKey] = isset($entityTotals[$entityKey])
                ? $entityTotals[$entityKey]->add($total)
                : $total;
        }

        $this->assertPromoMinTotal($resolvedPromoCode, $goodsTotal);

        $giftIncluded = $goodsTotal->greaterThanOrEqual($this->settings->giftThreshold);
        if ($giftIncluded) {
            $lineResults[] = $this->buildGiftLine();
        }

        $deliveryPrice = $this->resolveDeliveryPrice($command->deliveryType, $goodsTotal);
        $grandTotal = $goodsTotal->add($deliveryPrice);
        $discountTotal = $baseTotal->subtract($goodsTotal);
        $payments = $this->buildPayments($entityTotals, $deliveryPrice);

        return new CartCalculation(
            lines: $lineResults,
            goodsTotal: $goodsTotal,
            discountTotal: $discountTotal,
            deliveryPrice: $deliveryPrice,
            giftIncluded: $giftIncluded,
            grandTotal: $grandTotal,
            payments: $payments
        );
    }

    /**
     * Находит промокод и проверяет срок действия.
     *
     * Возвращает null, если код не задан: отсутствие промокода — нормальная
     * ситуация, а не ошибка. Несуществующий или просроченный код — исключение.
     *
     * @param ?string $promoCode код промокода или null
     * @param DateTimeImmutable $now момент проверки срока
     *
     * @return ?PromoCode найденный активный промокод или null
     *
     * @throws DomainException если код не найден или просрочен
     */
    private function resolvePromoCode(?string $promoCode, DateTimeImmutable $now): ?PromoCode
    {
        if ($promoCode === null) {
            return null;
        }

        $resolved = $this->promoCodeRepository->findByCode($promoCode);
        if ($resolved === null) {
            throw new DomainException(
                'Промокод не найден: ' . $promoCode,
                DomainException::PROMO_CODE_NOT_FOUND
            );
        }

        if (!$resolved->isActiveAt($now)) {
            throw new DomainException(
                'Промокод просрочен: ' . $promoCode,
                DomainException::PROMO_CODE_EXPIRED
            );
        }

        return $resolved;
    }

    /**
     * Проверяет минимальную сумму промокода по итогу обычных строк.
     *
     * @param ?PromoCode $resolved промокод или null
     * @param Money $goodsTotal сумма товаров после скидок и округления
     *
     * @return void
     *
     * @throws DomainException если сумма ниже порога промокода
     */
    private function assertPromoMinTotal(?PromoCode $resolved, Money $goodsTotal): void
    {
        if ($resolved === null || $resolved->minTotal === null) {
            return;
        }

        if (!$goodsTotal->greaterThanOrEqual($resolved->minTotal)) {
            // Клиенту нужны рубли с копейками, а не нормализованные шесть знаков.
            throw new DomainException(
                'Минимальная сумма промокода не достигнута: нужно ' . $resolved->minTotal->toRublesString(),
                DomainException::PROMO_CODE_MIN_TOTAL_NOT_REACHED
            );
        }
    }

    /**
     * Строит подарочную строку: цена из каталога, итог ноль.
     *
     * @return CartLineResult подарочная строка
     *
     * @throws LogicException если подарочный товар не найден в каталоге (ошибка конфигурации)
     */
    private function buildGiftLine(): CartLineResult
    {
        $giftItem = $this->catalogRepository->findBySku($this->settings->giftSku);
        if ($giftItem === null) {
            throw new LogicException(
                'Подарочный товар не найден в каталоге: ' . $this->settings->giftSku->value
            );
        }

        return new CartLineResult(
            sku: $giftItem->sku,
            title: $giftItem->title,
            unitPrice: Money::zero(),
            quantity: 1,
            base: Money::zero(),
            discountPercent: Percent::zero(),
            discount: Money::zero(),
            total: Money::zero(),
            isGift: true
        );
    }

    /**
     * Выбирает цену доставки по типу и порогу.
     *
     * @param DeliveryType $deliveryType тип доставки
     * @param Money $goodsTotal сумма товаров после скидок
     *
     * @return Money цена доставки, ноль для бесплатной стандартной
     */
    private function resolveDeliveryPrice(DeliveryType $deliveryType, Money $goodsTotal): Money
    {
        if ($deliveryType === DeliveryType::Express) {
            return $this->settings->expressDeliveryPrice;
        }

        return $goodsTotal->greaterThanOrEqual($this->settings->freeDeliveryThreshold)
            ? Money::zero()
            : $this->settings->standardDeliveryPrice;
    }

    /**
     * Разбивает итог на платежи по юрлицам.
     *
     * Доставка целиком относится на юрлицо с большей суммой товаров;
     * при равенстве — на юрлицо с лексикографически меньшим id, чтобы
     * результат был детерминированным.
     *
     * @param array<string, Money> $entityTotals суммы товаров по юрлицам
     * @param Money $deliveryPrice цена доставки
     *
     * @return Payment[] список платежей
     */
    private function buildPayments(array $entityTotals, Money $deliveryPrice): array
    {
        $mainEntityId = null;
        $mainTotal = Money::zero();

        foreach ($entityTotals as $entityKey => $total) {
            if ($total->greaterThan($mainTotal)
                || ($total->equals($mainTotal) && ($mainEntityId === null || strcmp($entityKey, $mainEntityId) < 0))
            ) {
                $mainEntityId = $entityKey;
                $mainTotal = $total;
            }
        }

        $payments = [];
        foreach ($entityTotals as $entityKey => $total) {
            $amount = ($entityKey === $mainEntityId) ? $total->add($deliveryPrice) : $total;
            $payments[] = new Payment(LegalEntityId::fromString($entityKey), $amount);
        }

        return $payments;
    }
}
