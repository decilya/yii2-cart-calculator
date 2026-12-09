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
     * @return CartCalculation посчитанная корзина
     * @throws DomainException если товар или промокод не найдены либо правило нарушено
     */
    public function calculate(CalculateCartCommand $command): CartCalculation
    {
        // ── БЛОК 1. МОМЕНТ ВРЕМЕНИ ─────────────────────────────────────────────
        // Часы — это ClockInterface (psr/clock), подставлен контейнером.
        // В проде SystemClock с поясом из настроек (Europe/Moscow),
        // в тестах — застывшие часы. Возвращает DateTimeImmutable.
        //
        // ПОЧЕМУ ОДИН РАЗ НА ВСЮ КОРЗИНУ: если брать now() внутри цикла
        // или внутри резолвера, расчёт, попавший на границу суток акции,
        // мог бы для первой строки видеть акцию активной, а для второй —
        // уже нет. Один момент = детерминизм: одна корзина = один ответ
        // при одинаковом входе, независимо от того, сколько микросекунд
        // длился цикл.
        $now = $this->clock->now();

        // ── БЛОК 2. ПРОМОКОД ───────────────────────────────────────────────────
        // resolvePromoCode(?string, DateTimeImmutable): ?PromoCode.
        // Три исхода:
        //   promoCode === null        → return null (промокода нет — это норма, не ошибка);
        //   код не найден             → DomainException PROMO_CODE_NOT_FOUND (422);
        //   найден, но !isActiveAt(now)→ DomainException PROMO_CODE_EXPIRED (422).
        // Проверка срока идёт ЗДЕСЬ, до цикла, чтобы просроченный код
        // не влиял на расчёт вообще и падал сразу, а не после половины строк.
        // Мин-сумма проверяется ПОЗЖЕ (блок 6), потому что для неё нужен
        // уже посчитанный итог товаров.
        $resolvedPromoCode = $this->resolvePromoCode($command->promoCode, $now);

        // Все акций категорий одним списком. VO CategoryPromotion уже созданы
        // при загрузке каталога (Фаза 0), здесь мы их не пересоздаём.
        // Передаём список в резолвер, а не ходим в репозиторий на каждую строку:
        // один поход за данными на весь расчёт.
        $promotions = $this->catalogRepository->findAllPromotions();

        // Скидка зарегистрированного: VO Percent из настроек (5%),
        // либо Percent::zero() если покупатель гость.
        // Тернарник здесь — это семантика "гость = нейтраль сложения",
        // а не затычка: ноль участвует в композиции как полноценное слагаемое.
        $registeredDiscount = $command->registered
            ? $this->settings->registeredDiscount
            : Percent::zero();

        // nullsafe-оператор ?->: если промокода нет ($resolvedPromoCode === null),
        // $promoPercent = null. Null здесь семантичен ("промо не применён")
        // и превратится в ноль ровно внутри DiscountComposition.
        // Выше по стеку null не течёт — это правило проекта.
        $promoPercent = $resolvedPromoCode?->percent;

        // ── БЛОК 3. ПОДГОТОВКА АККУМУЛЯТОРОВ ───────────────────────────────────
        // Композиция скидок — stateless-политика без зависимостей,
        // создаётся через new осознанно (подмена не планируется,
        // интерфейс ради одного правила был бы лишней прослойкой).
        $composition = new DiscountComposition();

        // База = сумма строк ДО скидок. Нужна только для discount_total в конце.
        // Money::zero() = "0.000000" (нормализованные шесть знаков).
        $baseTotal = Money::zero();

        // Итог товаров = сумма строк ПОСЛЕ всех скидок и округления.
        // Это "источник правды" для порогов подарка и доставки.
        $goodsTotal = Money::zero();

        // Порог промокода: null, если промокода нет или порога у него нет.
        // Нужен, чтобы не считать промежуточную сумму, когда проверять нечего.
        $promoMinTotal = $resolvedPromoCode?->minTotal;

        // Сумма товаров ПОСЛЕ акций и скидки зарегистрированного, но ДО промокода.
        // База для порога min_total: промокод не должен опускать сумму ниже
        // собственного порога и тем самым отменять себя. Строки округляются,
        // потому что порог сравнивается с рублёвой суммой, которую покупатель
        // увидел бы без промокода. В ответ эта сумма не попадает.
        $goodsTotalBeforePromo = Money::zero();

        // Суммы товаров по юрлицам: ключ — строка legal_entity_id ("nutrition"/"merch"),
        // значение — VO Money. Нужны для разбивки платежей и тай-брейка доставки.
        $entityTotals = [];

        // Результаты строк для ответа. Подарок добавится сюда же позже.
        $lineResults = [];

        // Флаг: применился ли промокод хоть к одной строке.
        // Нужен для ответа API, чтобы фронт мог показать предупреждение.
        $promoCodeApplied = false;

        // ── БЛОК 4. ЦИКЛ ПО СТРОКАМ КОРЗИНЫ ────────────────────────────────────
        foreach ($command->lines as $cartLine) {
            // $cartLine->sku — VO Sku (создан формой в toCommand после валидации).
            // findBySku возвращает ?CatalogItem; товар уже несёт VO Money (цена),
            // VO LegalEntityId, массив VO CategoryId — всё создано при загрузке каталога.
            $catalogItem = $this->catalogRepository->findBySku($cartLine->sku);

            // Товара нет в каталоге — бизнес-правило нарушено клиентом
            // (прислал несуществующий артикул) → DomainException → 422,
            // а не LogicException/500: это вина запроса, а не баг расчёта.
            if ($catalogItem === null) {
                throw new DomainException(
                    'Товар не найден в каталоге: ' . $cartLine->sku->value,
                    DomainException::CATALOG_ITEM_NOT_FOUND
                );
            }

            // БАЗА строки = цена × количество.
            // multiplyByQuantity(int): количество — счётчик домена (int),
            // не деньги; внутри bcmul на scale 6. Возвращает НОВЫЙ VO Money
            // (неизменяемость: исходная цена не мутирует).
            $base = $catalogItem->price->multiplyByQuantity($cartLine->quantity);

            // КАТЕГОРИЙНАЯ скидка: резолвер вернёт ?Percent — максимум
            // применимых акций (активна на $now, категория акции = товар или
            // его предок, категория акции не скрыта). null = акций нет.
            // $now передаётся параметром — тот самый единый момент из блока 1.
            $categoryPercent = $this->discountResolver->resolveForItem($catalogItem, $promotions, $now);

            // Промокод не действует на товары с акцией категории.
            // Если категорийная скидка есть — промокод к этой строке не применяется.
            $linePromoPercent = ($categoryPercent !== null) ? null : $promoPercent;

            // КОМПОЗИЦИЯ: registered + category + promo (если применим), аддитивно, потолок 100.
            // Внутри: addCapped(category ?? zero) затем addCapped(promo ?? zero).
            // Null превращается в ноль РОВНО здесь. Результат — новый VO Percent.
            $linePercent = $composition->compose($registeredDiscount, $categoryPercent, $linePromoPercent);

            // СКИДКА в деньгах = база × процент.
            // multiplyByPercent: bcmul на scale 12 (6+6, точное произведение),
            // затем bcdiv на 100 с усечением до scale 6 — возврат к масштабу
            // хранения. Округления здесь НЕТ: оно будет одно, ниже.
            $discount = $base->multiplyByPercent($linePercent);

            // ИТОГ строки = (база − скидка), округлённый до рубля half-up.
            // subtract бросит LogicException(→500) если ушёл в минус —
            // но потолок 100% гарантирует скидка ≤ база, так что это страховка
            // от бага, а не рабочий путь.
            // round() — ЕДИНСТВЕННОЕ округление во всём расчёте.
            // Если округлять ещё и discount или base — копейки накопятся дважды
            // и итог корзины перестанет равняться сумме строк.
            $total = $this->roundingPolicy->round($base->subtract($discount));

            // Промежуточный итог строки БЕЗ промокода: registered + категория.
            // Копится по ВСЕМ строкам: порог min_total отвечает на вопрос
            // 'достаточен ли заказ для промокода', а не 'дал бы промокод скидку'.
            // Промокод может быть активен по порогу и не дать выгоды, если весь
            // товар уже под акцией категории — это следствие правила, а не ошибка.
            // Отдельная композиция с null вместо вычитания promoPercent из
            // linePercent: потолок 100 мог обрезать сумму, и разность процентов
            // дала бы неверную базу.
            // Если промокод применился к этой строке — помечаем.
            if ($linePromoPercent !== null) {
                $promoCodeApplied = true;
            }

            if ($promoMinTotal !== null) {
                $percentBeforePromo = $composition->compose($registeredDiscount, $categoryPercent, null);
                $totalBeforePromo = $this->roundingPolicy->round(
                    $base->subtract($base->multiplyByPercent($percentBeforePromo))
                );
                $goodsTotalBeforePromo = $goodsTotalBeforePromo->add($totalBeforePromo);
            }

            // Read-модель строки для ответа. Все денежные поля — VO Money,
            // процент — VO Percent; контроллер позже вызовет toRublesString()/
            // toTrimmedString() для форматирования. isGift=false: подарок
            // добавляется отдельной строкой после цикла.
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

            // Копим базу (до скидок) — понадобится для discount_total.
            $baseTotal = $baseTotal->add($base);

            // Копим итог товаров как сумму УЖЕ ОКРУГЛЁННЫХ строк.
            // Именно поэтому goods_total в ответе всегда равен сумме line.total:
            // никаких повторных округлений на уровне корзины.
            $goodsTotal = $goodsTotal->add($total);

            // Копим сумму по юрлицу товара. isset-тернарник: первое появление
            // юрлица кладёт total, повторные — прибавляют. Ключ — строка value
            // VO LegalEntityId (массив не может ключевать объектами).
            $entityKey = $catalogItem->legalEntityId->value;
            $entityTotals[$entityKey] = isset($entityTotals[$entityKey])
                ? $entityTotals[$entityKey]->add($total)
                : $total;
        }

        // ── БЛОК 5. МИН-СУММА ПРОМОКОДА ────────────────────────────────────────
        // Проверяется ПОСЛЕ цикла: нужна посчитанная сумма.
        // База проверки — сумма строк после акций и скидки зарегистрированного,
        // но ДО промокода, без доставки. Порог отвечает на вопрос "тянет ли
        // корзина на промокод", а не "не уронил ли промокод корзину ниже порога".
        // Уход итога ниже порога после применения промокода — норма.
        // Граница включительна: ровно порог проходит, ждать порог плюс рубль не нужно.
        // Если промокода нет или minTotal === null — метод сразу return (норма).
        $this->assertPromoMinTotal($resolvedPromoCode, $goodsTotalBeforePromo);

        // ── БЛОК 6. ПОДАРОК ────────────────────────────────────────────────────
        // Порог сравнивается с goodsTotal ДО добавления подарка:
        // подарок не должен сам себе открывать порог (иначе рекурсия смысла).
        // greaterThanOrEqual — граница включительно: ровно 5000 → подарок есть.
        $giftIncluded = $goodsTotal->greaterThanOrEqual($this->settings->giftThreshold);
        if ($giftIncluded) {
            // buildGiftLine: отдельная строка, unitPrice/base/discount/total = Money::zero(),
            // isGift=true. В goodsTotal НЕ прибавляется (ноль и так не меняет сумму),
            // в entityTotals НЕ прибавляется — подарок не влияет на платежи и пороги.
            // Если подарочного SKU нет в каталоге → LogicException(→500):
            // это битая конфигурация, а не вина клиента.
            $lineResults[] = $this->buildGiftLine();
        }

        // ── БЛОК 7. ДОСТАВКА И ИТОГИ ───────────────────────────────────────────
        // express → всегда платная (settings->expressDeliveryPrice).
        // standard → бесплатна если goodsTotal >= freeDeliveryThreshold,
        //            иначе settings->standardDeliveryPrice.
        // Порог доставки считается от той же суммы, что и подарок,
        // но поля в настройках два — пороги можно развести без правки кода.
        $deliveryPrice = $this->resolveDeliveryPrice($command->deliveryType, $goodsTotal);

        // Итого к оплате = товары + доставка. Подарок ноль, поэтому не участвует.
        $grandTotal = $goodsTotal->add($deliveryPrice);

        // Эффективная скидка = база − итог товаров.
        // ПОЧЕМУ НЕ сумма построчных discount: при построчном округлении
        // сумма округлённых скидок не сошлась бы с разницей база−итог.
        // Это решение зафиксировано в README и тесте; суммы в ответе сходятся.
        $discountTotal = $baseTotal->subtract($goodsTotal);

        // Разбивка на платежи: доставка ЦЕЛИКОМ на юрлицо с большей суммой
        // товаров; при равенстве — на лексикографически меньший id (strcmp),
        // чтобы результат был детерминированным, а не "как массив развернулся".
        // Состав платежей = ровно те юрлица, чьи товары есть в корзине.
        $payments = $this->buildPayments($entityTotals, $deliveryPrice);

        // ── БЛОК 8. РЕЗУЛЬТАТ ──────────────────────────────────────────────────
        // Неизменяемая read-модель. Именованные аргументы — чтобы порядок
        // полей не был молчаливой ловушкой при рефакторинге.
        // Дальше контроллер presentCalculation() превратит VO в строки для JSON.
        return new CartCalculation(
            lines: $lineResults,
            goodsTotal: $goodsTotal,
            discountTotal: $discountTotal,
            deliveryPrice: $deliveryPrice,
            giftIncluded: $giftIncluded,
            promoCodeApplied: $promoCodeApplied,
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
     * Проверяет минимальную сумму промокода по корзине до промокода.
     *
     * База проверки — сумма строк после акций и скидки зарегистрированного,
     * но до применения промокода: иначе промокод опускал бы сумму ниже
     * собственного порога и отменял себя. Доставка в проверке не участвует.
     * Граница включительна: сумма, равная порогу, проходит.
     *
     * @param ?PromoCode $resolved промокод или null
     * @param Money $goodsTotalBeforePromo сумма товаров после акций, до промокода
     *
     * @return void
     *
     * @throws DomainException если сумма ниже порога промокода
     */
    private function assertPromoMinTotal(?PromoCode $resolved, Money $goodsTotalBeforePromo): void
    {
        if ($resolved === null || $resolved->minTotal === null) {
            return;
        }

        if (!$goodsTotalBeforePromo->greaterThanOrEqual($resolved->minTotal)) {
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
                || ($total->equals($mainTotal) && ($mainEntityId === null || strcmp((string)$entityKey, (string)$mainEntityId) < 0))
            ) {
                $mainEntityId = $entityKey;
                $mainTotal = $total;
            }
        }

        $payments = [];
        foreach ($entityTotals as $entityKey => $total) {
            $amount = ($entityKey === $mainEntityId) ? $total->add($deliveryPrice) : $total;
            $payments[] = new Payment(LegalEntityId::fromString((string)$entityKey), $amount);
        }

        return $payments;
    }
}
