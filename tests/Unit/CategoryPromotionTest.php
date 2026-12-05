<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;
use Dancecolor\Cart\Domain\Money\Percent;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет Value Object акции категории.
 *
 * Границы срока включительны с обеих сторон, как у промокода.
 */
final class CategoryPromotionTest extends TestCase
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
     * Активна в начале срока включительно.
     * @throws \Exception
     */
    public function testActiveAtStart(): void
    {
        $promotion = $this->promotion();
        $now = new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow);

        self::assertTrue($promotion->isActiveAt($now));
    }

    /**
     * Активна в конце срока включительно.
     * @throws \Exception
     */
    public function testActiveAtEnd(): void
    {
        $promotion = $this->promotion();
        $now = new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow);

        self::assertTrue($promotion->isActiveAt($now));
    }

    /**
     * Неактивна до начала срока.
     * @throws \Exception
     */
    public function testInactiveBeforeStart(): void
    {
        $promotion = $this->promotion();
        $now = new DateTimeImmutable('2026-11-30 23:59:59', $this->moscow);

        self::assertFalse($promotion->isActiveAt($now));
    }

    /**
     * Неактивна после конца срока.
     * @throws \Exception
     */
    public function testInactiveAfterEnd(): void
    {
        $promotion = $this->promotion();
        $now = new DateTimeImmutable('2027-01-01 00:00:00', $this->moscow);

        self::assertFalse($promotion->isActiveAt($now));
    }

    /**
     * @throws \Exception
     */
    private function promotion(): CategoryPromotion
    {
        return new CategoryPromotion(
            categoryId: CategoryId::fromString('protein'),
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow)
        );
    }
}
