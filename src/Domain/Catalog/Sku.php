<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Catalog;

use InvalidArgumentException;

/**
 * Артикул товара как значение.
 *
 * Строгий тип вместо сырой строки: в коде нельзя перепутать артикул с
 * идентификатором категории или юрлица, и нельзя передать пустое
 * значение, потому что конструктор проверяет формат.
 *
 * Значение нормализуется при создании: пробелы по краям отрезаются,
 * пустая строка после обрезки запрещена. Поэтому equals сравнивает
 * строки напрямую - оба объекта уже приведены к одному виду.
 */
final readonly class Sku
{
    /**
     * @var string нормализованный артикул
     */
    public string $value;

    /**
     * Проверяет и нормализует артикул.
     *
     * @param string $value артикул товара, возможно с пробелами по краям
     *
     * @throws InvalidArgumentException если артикул пуст после обрезки пробелов
     */
    private function __construct(string $value)
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Артикул товара не может быть пустым.');
        }

        $this->value = $trimmed;
    }

    /**
     * Создаёт артикул из строки.
     *
     * @param string $value артикул товара
     *
     * @return self новый объект артикула
     *
     * @throws InvalidArgumentException если артикул пуст
     */
    public static function fromString(string $value): self
    {
        return new self($value);
    }

    /**
     * Сравнивает два артикула.
     *
     * Сравнение идёт по нормализованным значениям: пробелы по краям
     * уже убраны в конструкторе, поэтому здесь достаточно равенства строк.
     *
     * @param self $other артикул для сравнения
     *
     * @return bool true, если артикулы одинаковые
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
