<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Money;

use LogicException;

/**
 * Неизменяемая денежная сумма в рублях, хранится строкой.
 *
 * Внутри — десятичная строка, нормализованная до шести знаков. Такой
 * масштаб принимает точные промежуточные значения процентного расчёта
 * и не даёт сравнивать суммы с потерей младших знаков. Вся арифметика
 * через `bcmath` с именованными аргументами. Float и int для денег
 * запрещены, разбиение "рубли отдельно, копейки отдельно" тоже: склейка
 * частей — лишний источник ошибок со знаком и ведущими нулями.
 *
 * Поле amount открыто как `public readonly`: это готовая к чтению
 * нормализованная строка, геттер-прокладка ей не нужна.
 *
 * Валюта в тестовом одна, рубли. Если понадобится мультивалюта, добавлю
 * `enum Currency` и проверку совпадения в операциях.
 *
 * Нарушение инварианта — это баг расчёта, поэтому бросается
 * `LogicException` и на границе HTTP превращается в 500, а не в 422.
 */
final class Money
{
    /**
     * Масштаб хранения и сравнения: шесть знаков после запятой.
     *
     * Выбран с запасом: проценты и деление дают дробные хвосты,
     * которые должны дожить до финального округления без потерь.
     */
    private const SCALE = 6;

    /**
     * Масштаб произведения суммы на процент: двенадцать знаков.
     *
     * Ровно 6 знаков суммы плюс 6 знаков процента: произведение
     * хранится точно до младшего разряда, без молчаливого усечения.
     */
    private const PRODUCT_SCALE = 12;

    /**
     * Масштаб формата ответа API: два знака, копейки.
     *
     * Это форматирование уже посчитанной суммы, а не арифметика
     * расчёта, поэтому масштаб отличается от SCALE и PRODUCT_SCALE.
     */
    private const OUTPUT_SCALE = 2;

    /**
     * @var string нормализованная сумма, ровно шесть знаков после запятой
     */
    public readonly string $amount;

    /**
     * Проверяет формат и нормализует сумму.
     *
     * Регулярка допускает неотрицательное число максимум с шестью
     * знаками после запятой. Семь и более знаков отвергаются, чтобы
     * младшие разряды не терялись молча при сравнении на scale 6.
     * Нормализация через bcadd приводит "100" к "100.000000", поэтому
     * все суммы внутри объекта имеют одинаковый вид.
     *
     * @param string $amount неотрицательная строка, максимум шесть знаков после запятой
     *
     * @throws LogicException если формат суммы недопустим
     */
    private function __construct(string $amount)
    {
        if (preg_match('/^\d+(\.\d{1,6})?$/', $amount) !== 1) {
            throw new LogicException('Сумма должна быть неотрицательной строкой, максимум шесть знаков после запятой.');
        }

        $this->amount = bcadd(num1: $amount, num2: '0', scale: self::SCALE);
    }

    /**
     * Создаёт сумму из строкового числа.
     *
     * @param string $amount неотрицательная строка, например "2490" или "949.05"
     *
     * @return self новый объект суммы
     *
     * @throws LogicException если формат суммы недопустим
     */
    public static function fromString(string $amount): self
    {
        return new self($amount);
    }

    /**
     * Нулевая сумма, стартовый аккумулятор для итогов.
     *
     * @return self сумма, равная нулю
     */
    public static function zero(): self
    {
        return new self('0');
    }

    /**
     * Складывает две суммы. Результат - новый объект.
     *
     * @param self $other второе слагаемое
     *
     * @return self сумма двух величин
     */
    public function add(self $other): self
    {
        return new self(bcadd(num1: $this->amount, num2: $other->amount, scale: self::SCALE));
    }

    /**
     * Вычитает сумму. Если результат уходит в минус, это ошибка расчёта.
     *
     * @param self $other вычитаемая сумма
     *
     * @return self разность
     *
     * @throws LogicException если разность отрицательная
     */
    public function subtract(self $other): self
    {
        $difference = bcsub(num1: $this->amount, num2: $other->amount, scale: self::SCALE);

        if (bccomp(num1: $difference, num2: '0', scale: self::SCALE) < 0) {
            throw new LogicException('Денежная сумма не может стать отрицательной.');
        }

        return new self($difference);
    }

    /**
     * Умножает сумму на целое количество.
     *
     * Количество — целое домена, не деньги: принимается int и приводится
     * к строке только на входе bcmath. Диапазон проверяется на границе
     * запроса, отрицательный результат конструктор отвергнет.
     *
     * @param int $quantity целое положительное количество
     *
     * @return self сумма, умноженная на количество
     */
    public function multiplyByQuantity(int $quantity): self
    {
        return new self(bcmul(num1: $this->amount, num2: (string)$quantity, scale: self::SCALE));
    }

    /**
     * Доля суммы по проценту.
     *
     * Произведение считается на масштабе 12 и хранится точно,
     * деление на сто усекает до масштаба хранения 6. Округления здесь
     * нет: финальное округление один раз на итог строки корзины.
     *
     * @param Percent $percent процент скидки
     *
     * @return self доля суммы, соответствующая проценту
     */
    public function multiplyByPercent(Percent $percent): self
    {
        $product = bcmul(num1: $this->amount, num2: $percent->value, scale: self::PRODUCT_SCALE);

        return new self(bcdiv(num1: $product, num2: '100', scale: self::SCALE));
    }

    /**
     * Сравнение строго больше, для тай-брейка платежей и поиска максимума.
     *
     * @param self $other сумма для сравнения
     *
     * @return bool true, если текущая сумма строго больше другой
     */
    public function greaterThan(self $other): bool
    {
        return bccomp(num1: $this->amount, num2: $other->amount, scale: self::SCALE) === 1;
    }

    /**
     * Сравнение больше либо равно, для проверки порогов.
     *
     * @param self $other сумма для сравнения
     *
     * @return bool true, если текущая сумма не меньше другой
     */
    public function greaterThanOrEqual(self $other): bool
    {
        return bccomp(num1: $this->amount, num2: $other->amount, scale: self::SCALE) >= 0;
    }

    /**
     * Точное сравнение двух сумм.
     *
     * Идёт через bccomp, а не через строку, потому что "100" и
     * "100.000000" - одна и та же сумма.
     *
     * @param self $other сумма для сравнения
     *
     * @return bool true, если суммы равны
     */
    public function equals(self $other): bool
    {
        return bccomp(num1: $this->amount, num2: $other->amount, scale: self::SCALE) === 0;
    }

    /**
     * Рублёвая строка с двумя знаками после запятой, для ответа API.
     *
     * Метод форматирует, а не округляет: `bcmath` с `OUTPUT_SCALE` отбрасывает
     * лишние знаки. Вызывать его нужно на уже округлённой сумме, иначе
     * 924.075 превратится в 924.07 без округления вверх. Исключение по
     * контракту README: построчный `discount` — точная скидка до округления
     * строки, в ответе она осознанно усекается до копеек.
     *
     * @return string сумма в формате "924.00"
     */
    public function toRublesString(): string
    {
        return bcadd(num1: $this->amount, num2: '0', scale: self::OUTPUT_SCALE);
    }
}
