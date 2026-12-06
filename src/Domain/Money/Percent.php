<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Money;

use LogicException;

/**
 * Процент скидки как значение.
 *
 * Хранится строкой и не превращается в float. Отдельный тип нужен,
 * чтобы в коде нельзя было случайно передать сырой процент туда, где
 * ждут деньги, и наоборот.
 *
 * Значение нормализуется в конструкторе до шести знаков, как у Money:
 * "10" и "10.0" внутри объекта выглядят одинаково. Сравнение всё равно
 * идёт через `bcmath`, а не через строку.
 *
 * Поле value открыто как `public readonly`: геттер-прокладка не нужна.
 *
 * Сравнение с сотней идёт на масштабе хранения 6: иначе "100.001"
 * прошёл бы валидацию из-за усечения младших знаков.
 */
final class Percent
{
    /**
     * Масштаб хранения и сравнения: шесть знаков после запятой.
     */
    private const SCALE = 6;

    /**
     * @var string нормализованное значение процента, шесть знаков после запятой
     */
    public readonly string $value;

    /**
     * Проверяет формат и диапазон процента, нормализует значение.
     *
     * Допускается неотрицательное число максимум с шестью знаками.
     * Верхняя граница 100 проверяется на масштабе хранения, чтобы
     * значения вроде "100.001" не прошли из-за усечения.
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

        $this->value = bcadd(num1: $value, num2: '0', scale: self::SCALE);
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
     * Нулевой процент: нейтраль сложения и отсутствие скидки.
     *
     * @return self процент, равный нулю
     */
    public static function zero(): self
    {
        return new self('0');
    }

    /**
     * Складывает проценты и обрезает сумму сотней.
     *
     * Потолок 100 — правило магазина: скидка не может превышать цену.
     * Результат — новый объект, исходные проценты не меняются.
     *
     * @param self $other второе слагаемое
     *
     * @return self сумма, не превышающая 100
     */
    public function addCapped(self $other): self
    {
        $sum = bcadd(num1: $this->value, num2: $other->value, scale: self::SCALE);

        if (bccomp(num1: $sum, num2: '100', scale: self::SCALE) > 0) {
            return new self('100');
        }

        return new self($sum);
    }

    /**
     * Точное сравнение двух процентов.
     *
     * Идёт через bccomp, а не через строку: "10" и "10.0" - один процент.
     *
     * @param self $other процент для сравнения
     *
     * @return bool true, если проценты равны
     */
    public function equals(self $other): bool
    {
        return bccomp(num1: $this->value, num2: $other->value, scale: self::SCALE) === 0;
    }

    /**
     * Сравнивает два процента: больше ли этот, чем другой.
     *
     * Сравнение идёт через bcmath, потому что проценты хранятся
     * десятичной строкой и лексикографическое сравнение строк дало бы
     * неверный порядок (девять больше десяти).
     *
     * @param self $other процент для сравнения
     *
     * @return bool true, если этот процент строго больше другого
     */
    public function greaterThan(self $other): bool
    {
        return bccomp(num1: $this->value, num2: $other->value, scale: self::SCALE) === 1;
    }

    /**
     * Значение для ответа API без хвостовых нулей.
     *
     * "25.000000" становится "25", "7.500000" — "7.5": нули убираются
     * строкой, точность не теряется и усечения нет.
     *
     * @return string процент без хвостовых нулей
     */
    public function toTrimmedString(): string
    {
        return rtrim(rtrim($this->value, '0'), '.');
    }
}
