<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Money;

/**
 * Округление до целого рубля по правилу половины вверх.
 *
 * Примеры: 104.5 -> 105, 949.05 -> 949, 99.99 -> 100.
 * Отрицательных сумм здесь нет, Money их не допускает.
 */
final class HalfUpToRuble implements RoundingPolicy
{
    /**
     * Округляет сумму до целого рубля.
     *
     * Прибавляем 0.5 и отсекаем дробную часть через scale 0.
     * bcmath именно отсекает, а не округляет, поэтому для положительных
     * чисел прибавление половины и даёт нужное правило:
     * 104.5 + 0.5 = 105.0 -> 105, а 949.05 + 0.5 = 949.55 -> 949.
     *
     * @param Money $money исходная сумма
     *
     * @return Money сумма, округлённая до целого рубля
     */
    public function round(Money $money): Money
    {
        $rounded = bcadd(num1: $money->amount, num2: '0.5', scale: 0);

        return Money::fromString($rounded);
    }
}
