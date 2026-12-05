<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Money;

use LogicException;

/**
 * Процент скидки как значение.
 *
 * Хранится строкой и не превращается в float. Отдельный тип нужен,
 * чтобы в коде нельзя было случайно передать сырой процент туда,
 * где ждут деньги, и наоборот.
 *
 * Поле value открыто как public readonly: геттер-прокладка не нужен.
 *
 * Сравнение с сотней идёт на полном масштабе: иначе "100.001"
 * проскочит валидацию из-за усечения до двух знаков.
 */
final class Percent
{
    /**
     * Масштаб сравнения с верхней границей.
     */
    private const SCALE = 6;

    /**
     * @var string значение процента, например "15" или "7.5"
     */
    public readonly string $value;

    /**
     * Проверяет формат и диапазон процента.
     *
     * Допускается неотрицательное число максимум с шестью знаками.
     * Верхняя граница 100 проверяется на scale 6, чтобы значения
     * вроде "100.001" не прошли из-за усечения.
     *
     * @param string $value значение процента строкой
     *
     * @throws LogicException если формат недопустим или процент выше 100
     */
    private function __construct(string $value)
    {
        if (preg_match('/^\d+(\.\d{1,6})?$/', $value) !== 1) {
            throw new LogicException('Процент должен быть неотрицательной строкой, максимум шесть знаков после запятой.');
        }

        if (bccomp(num1: $value, num2: '100', scale: self::SCALE) > 0) {
            throw new LogicException('Процент скидки не может быть выше 100.');
        }

        $this->value = $value;
    }

    /**
     * Создаёт процент из строки.
     *
     * @param string $value значение процента, например "15" или "7.5"
     *
     * @return self новый объект процента
     *
     * @throws LogicException если формат недопустим или процент выше 100
     */
    public static function fromString(string $value): self
    {
        return new self($value);
    }

    /**
     * Сравнивает два процента.
     *
     * Сравнение идёт по нормализованным значениям: обрезка
     * выполнена один раз в конструкторе, поэтому здесь достаточно
     * равенства строк.
     *
     * @param self $other процент для сравнения
     *
     * @return bool true, если проценты одинаковые
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Сравнивает два процента: больше ли этот, чем другой.
     *
     * Сравнение идёт по нормализованным значениям через bcmath,
     * потому что проценты хранятся десятичной строкой и лексикографическое
     * сравнение строк дало бы неверный порядок (девять больше десяти).
     *
     * @param self $other процент для сравнения
     *
     * @return bool true, если этот процент строго больше другого
     */
    public function greaterThan(self $other): bool
    {
        return bccomp(num1: $this->value, num2: $other->value, scale: 6) === 1;
    }
}
