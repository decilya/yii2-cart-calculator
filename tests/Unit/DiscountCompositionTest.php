<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Discount\DiscountComposition;
use Dancecolor\Cart\Domain\Money\Percent;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет композицию скидок корзины.
 *
 * Правило: скидка зарегистрированного, максимум категорийная и промокод
 * складываются аддитивно с потолком 100. Отсутствие категорийной акции
 * или промокода приходит как null и не ломает сложение.
 */
final class DiscountCompositionTest extends TestCase
{
    /**
     * Только скидка зарегистрированного: остальные отсутствуют.
     */
    public function testRegisteredOnly(): void
    {
        $total = (new DiscountComposition())->compose(Percent::fromString('5'), null, null);

        self::assertTrue($total->equals(Percent::fromString('5')));
    }

    /**
     * Зарегистрированный плюс категорийная акция.
     */
    public function testRegisteredAndCategory(): void
    {
        $total = (new DiscountComposition())->compose(Percent::fromString('5'), Percent::fromString('10'), null);

        self::assertTrue($total->equals(Percent::fromString('15')));
    }

    /**
     * Все три скидки складываются.
     */
    public function testAllThreeStack(): void
    {
        $total = (new DiscountComposition())->compose(
            Percent::fromString('5'),
            Percent::fromString('10'),
            Percent::fromString('10')
        );

        self::assertTrue($total->equals(Percent::fromString('25')));
    }

    /**
     * Потолок 100: сумма выше сотни обрезается, а не переполняет скидку.
     */
    public function testStackIsCappedAtHundred(): void
    {
        $total = (new DiscountComposition())->compose(
            Percent::fromString('50'),
            Percent::fromString('60'),
            Percent::fromString('10')
        );

        self::assertTrue($total->equals(Percent::fromString('100')));
    }

    /**
     * Ровно сто на границе: потолок не занижает точную сумму.
     */
    public function testExactHundredIsKept(): void
    {
        $total = (new DiscountComposition())->compose(
            Percent::fromString('50'),
            Percent::fromString('40'),
            Percent::fromString('10')
        );

        self::assertTrue($total->equals(Percent::fromString('100')));
    }

    /**
     * Дробные проценты складываются точно.
     */
    public function testDecimalPercentsStack(): void
    {
        $total = (new DiscountComposition())->compose(Percent::fromString('7.5'), Percent::fromString('2.5'), null);

        self::assertTrue($total->equals(Percent::fromString('10')));
    }

    /**
     * Нулевая скидка зарегистрированного не мешает остальным.
     */
    public function testZeroRegisteredKeepsOthers(): void
    {
        $total = (new DiscountComposition())->compose(
            Percent::zero(),
            Percent::fromString('10'),
            Percent::fromString('10')
        );

        self::assertTrue($total->equals(Percent::fromString('20')));
    }
}
