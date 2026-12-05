<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Money\HalfUpToRuble;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет денежный Value Object, процент и политику округления.
 *
 * Сравнения идут по нормализованному полю amount, а не через assertTrue:
 * при падении теста видно ожидаемое и полученное значение.
 * Часть тестов - регрессии на баги, найденные при ревью:
 * процент "100.001", сумма "0.0000001", двойное округление.
 * Магических бизнес-чисел здесь нет: пороговые значения живут в настройках
 * и проверяются тестами политик, а не тестом чистого Money.
 */
final class MoneyTest extends TestCase
{
    /**
     * Сложение сохраняет точность и не теряет копейки.
     */
    public function testAddKeepsPrecision(): void
    {
        $sum = Money::fromString('2490')->add(Money::fromString('2490'));

        self::assertSame(Money::fromString('4980')->amount, $sum->amount);
    }

    /**
     * Умножение на количество даёт сумму строки корзины.
     */
    public function testMultiplyByQuantity(): void
    {
        $line = Money::fromString('2490')->multiplyByQuantity('2');

        self::assertSame(Money::fromString('4980')->amount, $line->amount);
    }

    /**
     * Ноль нейтрален для сложения, годится как стартовый аккумулятор.
     */
    public function testZeroIsNeutralForAdd(): void
    {
        $sum = Money::zero()->add(Money::fromString('100'));

        self::assertSame(Money::fromString('100')->amount, $sum->amount);
    }

    /**
     * Доля по проценту считается точно, без двойного усечения.
     */
    public function testMultiplyByPercent(): void
    {
        $base = Money::fromString('2490')->multiplyByQuantity('2');
        $discount = $base->multiplyByPercent(Percent::fromString('15'));

        self::assertSame(Money::fromString('747')->amount, $discount->amount);
    }

    /**
     * Округление половины вверх на граничных значениях.
     */
    public function testRoundHalfUpToRuble(): void
    {
        $policy = new HalfUpToRuble();

        self::assertSame(Money::fromString('105')->amount, $policy->round(Money::fromString('104.5'))->amount);
        self::assertSame(Money::fromString('949')->amount, $policy->round(Money::fromString('949.05'))->amount);
        self::assertSame(Money::fromString('100')->amount, $policy->round(Money::fromString('99.99'))->amount);
    }

    /**
     * Сравнение больше либо равно на равенстве и по обе стороны от него.
     *
     * Десятичный кейс 100.01 проверяет сравнение не только целых рублей.
     */
    public function testGreaterThanOrEqualComparesAmounts(): void
    {
        $hundred = Money::fromString('100');

        self::assertTrue(Money::fromString('100')->greaterThanOrEqual($hundred));
        self::assertTrue(Money::fromString('100.01')->greaterThanOrEqual($hundred));
        self::assertFalse(Money::fromString('99.99')->greaterThanOrEqual($hundred));
    }

    /**
     * Выходной формат всегда с двумя знаками после запятой.
     */
    public function testToRublesStringHasTwoDecimals(): void
    {
        self::assertSame('924.00', Money::fromString('924')->toRublesString());
    }

    /**
     * Отрицательная сумма запрещена, это баг расчёта.
     */
    public function testSubtractBelowZeroIsForbidden(): void
    {
        $this->expectException(LogicException::class);

        Money::fromString('10')->subtract(Money::fromString('11'));
    }

    /**
     * Мусорная строка не принимается как сумма.
     */
    public function testGarbageAmountIsForbidden(): void
    {
        $this->expectException(LogicException::class);

        Money::fromString('abc');
    }

    /**
     * Регрессия: процент "100.001" не должен проходить валидацию.
     */
    public function testPercentAboveOneHundredIsForbidden(): void
    {
        $this->expectException(LogicException::class);

        Percent::fromString('100.001');
    }

    /**
     * Отрицательный процент запрещён.
     */
    public function testNegativePercentIsForbidden(): void
    {
        $this->expectException(LogicException::class);

        Percent::fromString('-1');
    }

    /**
     * Регрессия: семь знаков после запятой отвергаются, а не становятся нулём.
     */
    public function testTinyDecimalIsRejectedNotSilentlyZero(): void
    {
        $this->expectException(LogicException::class);

        Money::fromString('0.0000001');
    }
}
