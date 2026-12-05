<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Money;

use LogicException;

/**
 * Неизменяемая денежная сумма в рублях, хранящаяся строкой.
 *
 * Внутри - десятичная строка, нормализованная до шести знаков.
 * Такой масштаб принимает точные промежуточные значения процентного
 * расчёта и не даёт сравнивать суммы с потерей младших знаков.
 * Вся арифметика идёт через bcmath с именованными аргументами.
 * Float и int для денег запрещены, разбиение на две целые части
 * "рубли отдельно, копейки отдельно" тоже: склейка частей - лишний
 * источник ошибок со знаком и ведущими нулями.
 *
 * Поле amount открыто как public readonly: это готовая к чтению
 * нормализованная строка, геттер-прокладка для неё не нужен.
 *
 * Валюта в тестовом одна, рубли. Если появится мультивалюта,
 * добавляется enum Currency и проверка совпадения в операциях.
 *
 * Нарушение инварианта - это баг расчёта, поэтому бросается
 * LogicException и на границе HTTP превращается в 500, а не в 422.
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
     * Масштаб промежуточного умножения на процент.
     *
     * Выше финального, чтобы деление на сто не потеряло младшие знаки.
     */
    private const PRODUCT_SCALE = 8;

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
     * Нормализация через bcadd приводит "100" к "100.00", поэтому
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
     * Умножает сумму на целое количество строкой.
     *
     * Количество валидируется на границе запроса, здесь повторной
     * проверки нет. Отрицательное или мусорное значение всё равно не
     * пройдёт: конструктор отвергает нечисловой результат умножения.
     *
     * @param string $quantity целое положительное количество строкой
     *
     * @return self сумма, умноженная на количество
     */
    public function multiplyByQuantity(string $quantity): self
    {
        return new self(bcmul(num1: $this->amount, num2: $quantity, scale: self::SCALE));
    }

    /**
     * Доля суммы по проценту.
     *
     * Умножаем на значение процента и делим на сто один раз,
     * чтобы не усекать точность дважды. Промежуточный масштаб 8
     * выше финального 6, поэтому деление не теряет младшие знаки.
     * Результат не округляется: округление один раз на итог строки.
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
     * "100.00" - одна и та же сумма.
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
     * Метод форматирует, а не округляет: bcmath со scale 2 отсекает
     * лишние знаки. Вызывать его нужно на уже округлённой сумме,
     * иначе 924.75 превратится в 924.7 без округления вверх.
     *
     * @return string сумма в формате "924.00"
     */
    public function toRublesString(): string
    {
        return bcadd(num1: $this->amount, num2: '0', scale: 2);
    }
}
