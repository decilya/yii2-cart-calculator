<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Catalog;

use InvalidArgumentException;

/**
 * Идентификатор категории как значение.
 *
 * Отдельный тип нужен, чтобы в коде нельзя было подставить артикул
 * товара или идентификатор юрлица туда, где ждут категорию.
 *
 * Значение нормализуется при создании: пробелы по краям отрезаются,
 * пустая строка после обрезки запрещена.
 */
final readonly class CategoryId
{
    /**
     * @var string нормализованный идентификатор категории
     */
    public string $value;

    /**
     * Проверяет и нормализует идентификатор категории.
     *
     * @param string $value идентификатор категории, возможно с пробелами по краям
     *
     * @throws InvalidArgumentException если идентификатор пуст после обрезки пробелов
     */
    private function __construct(string $value)
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Идентификатор категории не может быть пустым.');
        }

        $this->value = $trimmed;
    }

    /**
     * Создаёт идентификатор категории из строки.
     *
     * @param string $value идентификатор категории
     *
     * @return self новый объект идентификатора
     *
     * @throws InvalidArgumentException если идентификатор пуст
     */
    public static function fromString(string $value): self
    {
        return new self($value);
    }

    /**
     * Сравнивает два идентификатора категории.
     *
     * @param self $other идентификатор для сравнения
     *
     * @return bool true, если идентификаторы одинаковые
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
