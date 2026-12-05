<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Domain\PromoCode\PromoCode;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет Value Object промокода.
 *
 * Промокод хранит код, процент, диапазон действия и опциональную
 * минимальную сумму. Тесты убеждаются, что границы срока включительны
 * с обеих сторон и что промокод без минимальной суммы валиден.
 *
 * Парсинг строк в даты не тестируется здесь: это ответственность
 * репозитория, а не VO.
 */
final class PromoCodeTest extends TestCase
{
    private DateTimeZone $moscow;

    /**
     * Инициализирует часовой пояс Москвы для тестов.
     */
    protected function setUp(): void
    {
        $this->moscow = new DateTimeZone('Europe/Moscow');
    }

    /**
     * Создаёт промокод из валидных данных.
     * @throws \Exception
     */
    public function testCreateFromValidData(): void
    {
        $promoCode = new PromoCode(
            code: 'WINTER10',
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );

        self::assertSame('WINTER10', $promoCode->code);
        self::assertTrue($promoCode->percent->equals(Percent::fromString('10')));
        self::assertNull($promoCode->minTotal);
    }

    /**
     * Создаёт промокод с минимальной суммой.
     * @throws \Exception
     */
    public function testCreateWithMinTotal(): void
    {
        $promoCode = new PromoCode(
            code: 'BIG15',
            percent: Percent::fromString('15'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: \Dancecolor\Cart\Domain\Money\Money::fromString('5000')
        );

        self::assertInstanceOf(\Dancecolor\Cart\Domain\Money\Money::class, $promoCode->minTotal);
        self::assertTrue($promoCode->minTotal->equals(\Dancecolor\Cart\Domain\Money\Money::fromString('5000')));
    }

    /**
     * Промокод активен в середине срока.
     * @throws \Exception
     */
    public function testIsActiveAtMidRange(): void
    {
        $promoCode = new PromoCode(
            code: 'WINTER10',
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $now = new DateTimeImmutable('2026-12-15 12:00:00', $this->moscow);

        self::assertTrue($promoCode->isActiveAt($now));
    }

    /**
     * Промокод активен в начале срока включительно.
     * @throws \Exception
     */
    public function testIsActiveAtStartDate(): void
    {
        $promoCode = new PromoCode(
            code: 'WINTER10',
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $now = new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow);

        self::assertTrue($promoCode->isActiveAt($now));
    }

    /**
     * Промокод активен в конце срока включительно.
     * @throws \Exception
     */
    public function testIsActiveAtEndDate(): void
    {
        $promoCode = new PromoCode(
            code: 'WINTER10',
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $now = new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow);

        self::assertTrue($promoCode->isActiveAt($now));
    }

    /**
     * Промокод неактивен до начала срока.
     * @throws \Exception
     */
    public function testIsNotActiveBeforeStart(): void
    {
        $promoCode = new PromoCode(
            code: 'WINTER10',
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $now = new DateTimeImmutable('2026-11-30 23:59:59', $this->moscow);

        self::assertFalse($promoCode->isActiveAt($now));
    }

    /**
     * Промокод неактивен после конца срока.
     * @throws \Exception
     */
    public function testIsNotActiveAfterEnd(): void
    {
        $promoCode = new PromoCode(
            code: 'WINTER10',
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow),
            minTotal: null
        );
        $now = new DateTimeImmutable('2027-01-01 00:00:00', $this->moscow);

        self::assertFalse($promoCode->isActiveAt($now));
    }
}
