<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Catalog;

use InvalidArgumentException;

/**
 * Идентификатор юридического лица как значение.
 *
 * Товары продают два юрлица, и идентификатор участвует в разбивке
 * оплаты на два платежа. Отдельный тип защищает от перепутанных
 * идентификаторов и от пустого значения, при котором платёж ни к
 * кому не привязан.
 *
 * Значение нормализуется при создании: пробелы по краям отрезаются,
 * пустая строка после обрезки запрещена.
 */
final readonly class LegalEntityId
{
    /**
     * @var string нормализованный идентификатор юрлица
     */
    public string $value;

    /**
     * Проверяет и нормализует идентификатор юрлица.
     *
     * @param string $value идентификатор юрлица, возможно с пробелами по краям
     *
     * @throws InvalidArgumentException если идентификатор пуст после обрезки пробелов
     */
    private function __construct(string $value)
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Идентификатор юрлица не может быть пустым.');
        }

        $this->value = $trimmed;
    }

    /**
     * Создаёт идентификатор юрлица из строки.
     *
     * @param string $value идентификатор юрлица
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
     * Сравнивает два идентификатора юрлица.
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
