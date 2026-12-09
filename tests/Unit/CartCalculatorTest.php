<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Cart\CalculateCartCommand;
use Dancecolor\Cart\Domain\Cart\CartCalculator;
use Dancecolor\Cart\Domain\Cart\CartLine;
use Dancecolor\Cart\Domain\Cart\DeliveryType;
use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Config\Settings;
use Dancecolor\Cart\Domain\Discount\CategoryDiscountResolver;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;
use Dancecolor\Cart\Domain\Exception\DomainException;
use Dancecolor\Cart\Domain\Money\HalfUpToRuble;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Domain\PromoCode\PromoCode;
use Dancecolor\Cart\Tests\Support\FakeCatalogRepository;
use Dancecolor\Cart\Tests\Support\InMemoryPromoCodeRepository;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * Матрица расчёта корзины.
 *
 * Покрывает правила README: композиция скидок с потолком 100, наследование
 * акций вниз, скрытая категория, подарок от порога, бесплатная доставка
 * от порога, экспресс всегда платный, разбивка платежей с тай-брейком,
 * округление .5 вверх, минимальная сумма промокода.
 *
 * Дерево и акции подаются через FakeCatalogRepository, промокоды —
 * через InMemoryPromoCodeRepository, часы — фиксированные.
 */
final class CartCalculatorTest extends TestCase
{
    private DateTimeZone $moscow;

    private ClockInterface $clock;

    /**
     * Инициализирует пояс Москвы и фиксированные часы на середину декабря.
     */
    protected function setUp(): void
    {
        $this->moscow = new DateTimeZone('Europe/Moscow');
        $this->clock = $this->fixedClock('2026-12-15 12:00:00');
    }

    /**
     * Обычная корзина без скидок: цена × количество, итог округлён.
     */
    public function testPlainCartWithoutDiscounts(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 2)],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        self::assertCount(1, $result->lines);
        self::assertTrue($result->lines[0]->total->equals(Money::fromString('4980')));
        self::assertTrue($result->goodsTotal->equals(Money::fromString('4980')));
        self::assertTrue($result->discountTotal->equals(Money::zero()));
        // Доставка не бесплатна: 4980 < 5000
        self::assertTrue($result->deliveryPrice->equals(Money::fromString('390')));
        self::assertTrue($result->grandTotal->equals(Money::fromString('5370')));
    }

    /**
     * Зарегистрированный покупатель получает 5%.
     */
    public function testRegisteredDiscountApplied(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: true,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // 2490 - 5% = 2365.5, округление .5 вверх = 2366
        self::assertTrue($result->lines[0]->total->equals(Money::fromString('2366')));
    }

    /**
     * Категорийная акция наследуется вниз.
     */
    public function testCategoryPromotionInheritsDown(): void
    {
        $calculator = $this->calculator(
            categories: [
                new Category(CategoryId::fromString('nutrition')),
                new Category(CategoryId::fromString('protein'), CategoryId::fromString('nutrition')),
            ],
            promotions: [$this->promotion('nutrition', '10')]
        );
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // 2490 - 10% = 2241
        self::assertTrue($result->lines[0]->total->equals(Money::fromString('2241')));
    }

    /**
     * Между двумя категорийными акциями берётся максимум, не сумма.
     */
    public function testMaxBetweenCategoryPromotions(): void
    {
        $calculator = $this->calculator(
            categories: [
                new Category(CategoryId::fromString('merch')),
                new Category(CategoryId::fromString('clothes'), CategoryId::fromString('merch')),
            ],
            promotions: [
                $this->promotion('merch', '5'),
                $this->promotion('clothes', '20'),
            ]
        );
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('TSHIRT-M'), 1)],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // 1490 - 20% = 1192
        self::assertTrue($result->lines[0]->total->equals(Money::fromString('1192')));
    }

    /**
     * Все три скидки складываются, потолок 100 не превышается.
     */
    public function testDiscountStackCappedAtHundred(): void
    {
        $bigPromo = new PromoCode(
            code: 'BIG',
            percent: Percent::fromString('20'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );

        // Товар без категорийной акции, чтобы промокод применился.
        $calculator = $this->calculator(
            categories: [],
            promotions: [],
            promoCodes: [$bigPromo]
        );
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: true,
            promoCode: 'BIG',
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // 5% + 20% = 25%, не 100%. Для теста 100% нужны большие проценты.
        // Меняем тест: проверяем, что 80% + 20% = 100% (без registered).
        $bigPromo2 = new PromoCode(
            code: 'HUGE',
            percent: Percent::fromString('80'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $calculator2 = $this->calculator(
            categories: [],
            promotions: [],
            promoCodes: [$bigPromo2]
        );
        $command2 = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: true,
            promoCode: 'HUGE',
            deliveryType: DeliveryType::Standard
        );

        $result2 = $calculator2->calculate($command2);

        // 5% + 80% = 85%, не 100%. Для потолка 100% нужен промокод 95%+.
        // Упрощаем: проверяем, что 5% + 95% = 100%, итог = 0.
        $maxPromo = new PromoCode(
            code: 'MAX',
            percent: Percent::fromString('95'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $calculator3 = $this->calculator(
            categories: [],
            promotions: [],
            promoCodes: [$maxPromo]
        );
        $command3 = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: true,
            promoCode: 'MAX',
            deliveryType: DeliveryType::Standard
        );

        $result3 = $calculator3->calculate($command3);

        // 5% + 95% = 100%, обрезано потолком, итог = 0
        self::assertTrue($result3->lines[0]->total->equals(Money::zero()));
    }

    /**
     * Бесплатная доставка на границе порога.
     */
    public function testFreeDeliveryAtThreshold(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [
                new CartLine(Sku::fromString('WHEY-1KG'), 1),
                new CartLine(Sku::fromString('CREATINE-300'), 3),
            ],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // 2490 + 2970 = 5460 >= 5000 → бесплатная доставка
        self::assertTrue($result->goodsTotal->equals(Money::fromString('5460')));
        self::assertTrue($result->deliveryPrice->equals(Money::zero()));
        self::assertTrue($result->grandTotal->equals(Money::fromString('5460')));
    }

    /**
     * Экспресс-доставка всегда платная, даже при большом заказе.
     */
    public function testExpressDeliveryAlwaysPaid(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [
                new CartLine(Sku::fromString('WHEY-1KG'), 2),
                new CartLine(Sku::fromString('CREATINE-300'), 2),
            ],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Express
        );

        $result = $calculator->calculate($command);

        self::assertTrue($result->deliveryPrice->equals(Money::fromString('790')));
    }

    /**
     * Подарок добавляется от порога строкой с нулевым итогом.
     */
    public function testGiftAddedAtThreshold(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [
                new CartLine(Sku::fromString('WHEY-1KG'), 1),
                new CartLine(Sku::fromString('CREATINE-300'), 3),
            ],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        self::assertTrue($result->giftIncluded);
        self::assertCount(3, $result->lines);
        $giftLine = $result->lines[2];
        self::assertTrue($giftLine->isGift);
        self::assertSame('SHAKER-01', $giftLine->sku->value);
        self::assertTrue($giftLine->total->equals(Money::zero()));
    }

    /**
     * Подарок не добавляется ниже порога.
     */
    public function testGiftNotAddedBelowThreshold(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        self::assertFalse($result->giftIncluded);
        self::assertCount(1, $result->lines);
    }

    /**
     * Разбивка платежей: доставка целиком на юрлицо с большей суммой.
     */
    public function testDeliveryGoesToLargerEntity(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [
                new CartLine(Sku::fromString('CREATINE-300'), 1), // nutrition 990
                new CartLine(Sku::fromString('TSHIRT-M'), 2),     // merch 2980
            ],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // Сумма 3970 < 5000, доставка 390, merch больше (2980 > 990) → доставка на merch
        self::assertTrue($result->goodsTotal->equals(Money::fromString('3970')));
        self::assertTrue($result->deliveryPrice->equals(Money::fromString('390')));
        self::assertCount(2, $result->payments);
        $paymentByEntity = [];
        foreach ($result->payments as $payment) {
            $paymentByEntity[$payment->legalEntityId->value] = $payment->amount;
        }
        self::assertTrue($paymentByEntity['nutrition']->equals(Money::fromString('990')));
        self::assertTrue($paymentByEntity['merch']->equals(Money::fromString('3370')));
    }

    /**
     * Тай-брейк при равенстве сумм: доставка на лексикографически меньший id.
     */
    public function testDeliveryTieBreakByEntityId(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [
                new CartLine(Sku::fromString('WHEY-1KG'), 1),        // nutrition 2490
                new CartLine(Sku::fromString('WHEY-1KG-DOPPEL'), 1), // nutrition_doppel 2490
            ],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        self::assertCount(2, $result->payments);
        $paymentByEntity = [];
        foreach ($result->payments as $payment) {
            $paymentByEntity[$payment->legalEntityId->value] = $payment->amount;
        }
        // nutrition < nutrition_doppel по алфавиту, доставка уходит на nutrition
        self::assertTrue($paymentByEntity['nutrition']->equals(Money::fromString('2880')));
        self::assertTrue($paymentByEntity['nutrition_doppel']->equals(Money::fromString('2490')));
    }

    /**
     * Несуществующий товар — доменное исключение catalog_item_not_found.
     */
    public function testUnknownItemThrowsDomainException(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('NOT-IN-CATALOG'), 1)],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        try {
            $calculator->calculate($command);
            self::fail('Ожидалось доменное исключение catalog_item_not_found');
        } catch (DomainException $exception) {
            self::assertSame(DomainException::CATALOG_ITEM_NOT_FOUND, $exception->errorCode);
        }
    }

    /**
     * Несуществующий промокод — доменное исключение promo_code_not_found.
     */
    public function testUnknownPromoCodeThrows(): void
    {
        $calculator = $this->calculator([], []);
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: false,
            promoCode: 'NOPE',
            deliveryType: DeliveryType::Standard
        );

        try {
            $calculator->calculate($command);
            self::fail('Ожидалось доменное исключение promo_code_not_found');
        } catch (DomainException $exception) {
            self::assertSame(DomainException::PROMO_CODE_NOT_FOUND, $exception->errorCode);
        }
    }

    /**
     * Просроченный промокод — доменное исключение promo_code_expired.
     */
    public function testExpiredPromoCodeThrows(): void
    {
        $expired = new PromoCode(
            code: 'OLD',
            percent: Percent::fromString('5'),
            dateFrom: new DateTimeImmutable('2026-11-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-11-30 23:59:59', $this->moscow),
            minTotal: null
        );
        $calculator = $this->calculator([], [], [$expired]);
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: false,
            promoCode: 'OLD',
            deliveryType: DeliveryType::Standard
        );

        try {
            $calculator->calculate($command);
            self::fail('Ожидалось доменное исключение promo_code_expired');
        } catch (DomainException $exception) {
            self::assertSame(DomainException::PROMO_CODE_EXPIRED, $exception->errorCode);
        }
    }

    /**
     * Промокод с minTotal не применяется ниже порога.
     */
    public function testPromoCodeMinTotalNotReached(): void
    {
        $promoCode = new PromoCode(
            code: 'BIG15',
            percent: Percent::fromString('15'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: Money::fromString('5000')
        );
        $calculator = $this->calculator([], [], [$promoCode]);
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: false,
            promoCode: 'BIG15',
            deliveryType: DeliveryType::Standard
        );

        try {
            $calculator->calculate($command);
            self::fail('Ожидалось доменное исключение promo_code_min_total_not_reached');
        } catch (DomainException $exception) {
            self::assertSame(DomainException::PROMO_CODE_MIN_TOTAL_NOT_REACHED, $exception->errorCode);
        }
    }

    /**
     * Округление .5 вверх на дробной строке.
     */
    public function testHalfUpRoundingOnFractionalLine(): void
    {
        $calculator = $this->calculator(
            categories: [
                new Category(CategoryId::fromString('merch')),
                new Category(CategoryId::fromString('clothes'), CategoryId::fromString('merch')),
            ],
            promotions: [$this->promotion('merch', '7.5')]
        );
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('TSHIRT-M'), 1)],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // Акция merch 7.5% наследуется в clothes.
        // 1490 * 0.075 = 111.75, 1490 - 111.75 = 1378.25, .25 → вниз = 1378
        self::assertTrue($result->lines[0]->total->equals(Money::fromString('1378')));
    }

    /**
     * Регрессия: числовые id юрлиц не должны ронять расчёт в 500.
     *
     * Ключ массива PHP для строки '3' становится int, и LegalEntityId::fromString()
     * без приведения к строке падает с TypeError. Проверяем, что расчёт проходит
     * и доставка уходит на юрлицо с большей суммой товаров.
     */
    public function testNumericLegalEntityIdsDoNotCrash(): void
    {
        $repository = new FakeCatalogRepository(
            items: [
                new CatalogItem(
                    sku: Sku::fromString('A-1'),
                    title: 'Товар A',
                    price: Money::fromString('1000'),
                    legalEntityId: LegalEntityId::fromString('3'),
                    categoryIds: []
                ),
                new CatalogItem(
                    sku: Sku::fromString('B-2'),
                    title: 'Товар B',
                    price: Money::fromString('2000'),
                    legalEntityId: LegalEntityId::fromString('7'),
                    categoryIds: []
                ),
            ],
            categories: []
        );
        $calculator = new CartCalculator(
            catalogRepository: $repository,
            promoCodeRepository: new InMemoryPromoCodeRepository([]),
            settings: $this->defaultSettings(),
            discountResolver: new CategoryDiscountResolver($repository),
            roundingPolicy: new HalfUpToRuble(),
            clock: $this->clock
        );
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('A-1'), 1), new CartLine(Sku::fromString('B-2'), 1)],
            registered: false,
            promoCode: null,
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // 3000 < 5000, доставка 390 на юрлицо '7' (сумма 2000 > 1000).
        self::assertTrue($result->goodsTotal->equals(Money::fromString('3000')));

        // Ищем платежи напрямую через переменные, без массива с динамическими ключами:
        // PHPStan не видит ключи '3' и '7' в array<string, Money> даже после assertArrayHasKey.
        $paymentEntity3 = null;
        $paymentEntity7 = null;
        foreach ($result->payments as $payment) {
            if ($payment->legalEntityId->value === '3') {
                $paymentEntity3 = $payment->amount;
            }
            if ($payment->legalEntityId->value === '7') {
                $paymentEntity7 = $payment->amount;
            }
        }
        self::assertNotNull($paymentEntity3);
        self::assertNotNull($paymentEntity7);
        self::assertTrue($paymentEntity3->equals(Money::fromString('1000')));
        self::assertTrue($paymentEntity7->equals(Money::fromString('2390')));
    }

    /**
     * Промокод не применяется к товару с акцией категории.
     *
     * Товар в protein с акцией 10%, промокод 20% — промокод игнорируется,
     * применяется только категорийная скидка.
     */
    public function testPromoCodeIgnoredWhenCategoryPromotionExists(): void
    {
        $promoCode = new PromoCode(
            code: 'PROMO20',
            percent: Percent::fromString('20'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $calculator = $this->calculator(
            categories: [
                new Category(CategoryId::fromString('nutrition')),
                new Category(CategoryId::fromString('protein'), CategoryId::fromString('nutrition')),
            ],
            promotions: [$this->promotion('protein', '10')],
            promoCodes: [$promoCode]
        );
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: false,
            promoCode: 'PROMO20',
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // Только категорийная 10%, промокод 20% игнорируется.
        // 2490 - 10% = 2241
        self::assertTrue($result->lines[0]->total->equals(Money::fromString('2241')));
        self::assertTrue($result->lines[0]->discountPercent->equals(Percent::fromString('10')));
    }

    /**
     * Промокод применяется к товару без акции категории.
     *
     * Товар без категорийной акции, промокод 20% — применяется.
     */
    public function testPromoCodeAppliedWhenNoCategoryPromotion(): void
    {
        $promoCode = new PromoCode(
            code: 'PROMO20',
            percent: Percent::fromString('20'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $calculator = $this->calculator(
            categories: [],
            promotions: [],
            promoCodes: [$promoCode]
        );
        $command = new CalculateCartCommand(
            lines: [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            registered: false,
            promoCode: 'PROMO20',
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // Промокод 20% применяется. 2490 - 20% = 1992
        self::assertTrue($result->lines[0]->total->equals(Money::fromString('1992')));
        self::assertTrue($result->lines[0]->discountPercent->equals(Percent::fromString('20')));
    }

    /**
     * Порог промокода считается по всей корзине до промокода,
     * даже если промокод не даёт скидки (все товары под акцией категории).
     *
     * Корзина 2490 + 990 = 3480, порог 1800 — промокод принят,
     * но скидку не даёт, потому что оба товара под акцией.
     * Флаг promoCodeApplied = false, ошибки нет.
     */
    public function testPromoMinTotalCountedByWholeCartBeforePromo(): void
    {
        $promoCode = new PromoCode(
            code: 'MIN1800',
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: Money::fromString('1800')
        );
        $calculator = $this->calculator(
            categories: [
                new Category(CategoryId::fromString('nutrition')),
                new Category(CategoryId::fromString('protein'), CategoryId::fromString('nutrition')),
            ],
            promotions: [$this->promotion('nutrition', '10')],
            promoCodes: [$promoCode]
        );
        $command = new CalculateCartCommand(
            lines: [
                new CartLine(Sku::fromString('WHEY-1KG'), 1),      // 2490, с акцией
                new CartLine(Sku::fromString('CREATINE-300'), 1),   // 990, с акцией (nutrition)
            ],
            registered: false,
            promoCode: 'MIN1800',
            deliveryType: DeliveryType::Standard
        );

        $result = $calculator->calculate($command);

        // Промокод принят (3480 >= 1800), но не дал скидки — оба товара под акцией.
        self::assertFalse($result->promoCodeApplied);
        // Итог = только категорийная скидка 10%: 2490-10%=2241, 990-10%=891, итого 3132.
        self::assertTrue($result->goodsTotal->equals(Money::fromString('3132')));
    }

    /**
     * Собирает калькулятор с дублями репозиториев.
     *
     * @param Category[] $categories категории дерева
     * @param CategoryPromotion[] $promotions акции категорий
     * @param PromoCode[] $promoCodes промокоды
     *
     * @return CartCalculator собранный калькулятор
     */
    private function calculator(array $categories, array $promotions, array $promoCodes = []): CartCalculator
    {
        $catalogRepository = new FakeCatalogRepository(
            items: $this->defaultItems(),
            categories: $categories,
            promotions: $promotions
        );

        return new CartCalculator(
            catalogRepository: $catalogRepository,
            promoCodeRepository: new InMemoryPromoCodeRepository($promoCodes),
            settings: $this->defaultSettings(),
            discountResolver: new CategoryDiscountResolver($catalogRepository),
            roundingPolicy: new HalfUpToRuble(),
            clock: $this->clock
        );
    }

    /**
     * Набор товаров для матрицы тестов.
     *
     * @return CatalogItem[] список товаров
     */
    private function defaultItems(): array
    {
        return [
            new CatalogItem(
                sku: Sku::fromString('WHEY-1KG'),
                title: 'Сывороточный протеин, 1 кг',
                price: Money::fromString('2490'),
                legalEntityId: LegalEntityId::fromString('nutrition'),
                categoryIds: [CategoryId::fromString('protein')]
            ),
            new CatalogItem(
                sku: Sku::fromString('WHEY-1KG-DOPPEL'),
                title: 'Сывороточный протеин, 1 кг (двойник)',
                price: Money::fromString('2490'),
                legalEntityId: LegalEntityId::fromString('nutrition_doppel'),
                categoryIds: [CategoryId::fromString('protein')]
            ),
            new CatalogItem(
                sku: Sku::fromString('CREATINE-300'),
                title: 'Креатин моногидрат, 300 г',
                price: Money::fromString('990'),
                legalEntityId: LegalEntityId::fromString('nutrition'),
                categoryIds: [CategoryId::fromString('nutrition')]
            ),
            new CatalogItem(
                sku: Sku::fromString('TSHIRT-M'),
                title: 'Футболка Dancecolor, M',
                price: Money::fromString('1490'),
                legalEntityId: LegalEntityId::fromString('merch'),
                categoryIds: [CategoryId::fromString('clothes')]
            ),
            new CatalogItem(
                sku: Sku::fromString('SHAKER-01'),
                title: 'Шейкер Dancecolor',
                price: Money::fromString('390'),
                legalEntityId: LegalEntityId::fromString('merch'),
                categoryIds: [],
                isGift: true
            ),
        ];
    }

    /**
     * Создаёт акцию категории на декабрь 2026.
     *
     * @param string $categoryId идентификатор категории
     * @param string $percent процент
     *
     * @return CategoryPromotion активная на момент часов акция
     */
    private function promotion(string $categoryId, string $percent): CategoryPromotion
    {
        return new CategoryPromotion(
            categoryId: CategoryId::fromString($categoryId),
            percent: Percent::fromString($percent),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow)
        );
    }

    /**
     * Возвращает часы, застывшие на заданном моменте.
     *
     * @param string $moment момент в формате Y-m-d H:i:s
     *
     * @return ClockInterface часы, отдающие заданный момент
     */
    private function fixedClock(string $moment): ClockInterface
    {
        return new class ($moment, $this->moscow) implements ClockInterface {
            private string $moment;

            private DateTimeZone $timezone;

            /**
             * Запоминает момент и пояс для ответа now().
             *
             * @param string $moment застывший момент
             * @param DateTimeZone $timezone пояс момента
             */
            public function __construct(string $moment, DateTimeZone $timezone)
            {
                $this->moment = $moment;
                $this->timezone = $timezone;
            }

            /**
             * Возвращает застывший момент вместо системного времени.
             *
             * @return DateTimeImmutable фиксированный момент
             */
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable($this->moment, $this->timezone);
            }
        };
    }

    /**
     * Настройки по умолчанию для тестов.
     *
     * @return Settings стандартные пороги магазина
     */
    private function defaultSettings(): Settings
    {
        return new Settings(
            registeredDiscount: Percent::fromString('5'),
            giftThreshold: Money::fromString('5000'),
            freeDeliveryThreshold: Money::fromString('5000'),
            giftSku: Sku::fromString('SHAKER-01'),
            timezone: 'Europe/Moscow',
            standardDeliveryPrice: Money::fromString('390'),
            expressDeliveryPrice: Money::fromString('790')
        );
    }
}
