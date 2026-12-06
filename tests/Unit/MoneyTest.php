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
 * процент "100.001", сумма "0.0000001", двойное округление,
 * строковое сравнение процентов "10" и "10.0".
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
        $line = Money::fromString('2490')->multiplyByQuantity(2);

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
        $base = Money::fromString('2490')->multiplyByQuantity(2);
        $discount = $base->multiplyByPercent(Percent::fromString('15'));

        self::assertSame(Money::fromString('747')->amount, $discount->amount);
    }

    /**
     * Дробная строка округляется один раз, без промежуточного округления.
     *
     * 999 со скидкой 7.5% даёт 924.075, итог строки - 924.
     */
    public function testSingleRoundingOnFractionalLine(): void
    {
        $base = Money::fromString('999');
        $discount = $base->multiplyByPercent(Percent::fromString('7.5'));
        $lineTotal = (new HalfUpToRuble())->round($base->subtract($discount));

        self::assertSame(Money::fromString('924')->amount, $lineTotal->amount);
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
     * Сравнение больше либо равно на границе порога и по обе стороны.
     *
     * Десятичные кейсы 5000.01 и 4999.99 проверяют сравнение не только
     * целых рублей: младшие знаки не должны теряться при сравнении.
     */
    public function testGreaterThanOrEqualOnThreshold(): void
    {
        $threshold = Money::fromString('5000');

        self::assertTrue(Money::fromString('5000')->greaterThanOrEqual($threshold));
        self::assertTrue(Money::fromString('5000.01')->greaterThanOrEqual($threshold));
        self::assertTrue(Money::fromString('5001')->greaterThanOrEqual($threshold));
        self::assertFalse(Money::fromString('4999.99')->greaterThanOrEqual($threshold));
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
     * Регрессия: проценты сравниваются численно, а не строкой.
     *
     * "10" и "10.0" - один процент; значение внутри нормализовано.
     */
    public function testPercentEqualsComparesNumerically(): void
    {
        self::assertTrue(Percent::fromString('10')->equals(Percent::fromString('10.0')));
        self::assertFalse(Percent::fromString('10')->equals(Percent::fromString('10.5')));
        self::assertSame('10.000000', Percent::fromString('10')->value);
    }

    /**
     * Ноль процента нейтрален для сложения с потолком.
     */
    public function testPercentZeroIsNeutralForAddCapped(): void
    {
        $sum = Percent::fromString('15')->addCapped(Percent::zero());

        self::assertTrue($sum->equals(Percent::fromString('15')));
    }

    /**
     * Сложение процентов ниже сотни даёт точную сумму.
     */
    public function testPercentAddCappedKeepsExactSum(): void
    {
        $sum = Percent::fromString('7.5')->addCapped(Percent::fromString('2.5'));

        self::assertTrue($sum->equals(Percent::fromString('10')));
    }

    /**
     * Сложение процентов обрезается сотней, а не переполняет скидку.
     */
    public function testPercentAddCappedStopsAtHundred(): void
    {
        $sum = Percent::fromString('80')->addCapped(Percent::fromString('40'));

        self::assertTrue($sum->equals(Percent::fromString('100')));
    }

    /**
     * Регрессия: семь знаков после запятой отвергаются, а не становятся нулём.
     */
    public function testTinyDecimalIsRejectedNotSilentlyZero(): void
    {
        $this->expectException(LogicException::class);

        Money::fromString('0.0000001');
    }

    /**
     * Формат процента для ответа: без хвостовых нулей, без усечения.
     */
    public function testPercentToTrimmedString(): void
    {
        self::assertSame('25', Percent::fromString('25')->toTrimmedString());
        self::assertSame('7.5', Percent::fromString('7.5')->toTrimmedString());
        self::assertSame('0', Percent::zero()->toTrimmedString());
        self::assertSame('100', Percent::fromString('100')->toTrimmedString());
    }
}
