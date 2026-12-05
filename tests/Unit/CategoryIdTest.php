<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\CategoryId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет Value Object идентификатора категории.
 *
 * CategoryId - строгий тип вместо сырой строки: пустые значения
 * запрещены, пробелы по краям нормализуются, сравнение идёт по значению.
 */
final class CategoryIdTest extends TestCase
{
    /**
     * Создаёт идентификатор из валидной строки.
     */
    public function testCreateFromValidString(): void
    {
        $id = CategoryId::fromString('nutrition');

        self::assertSame('nutrition', $id->value);
    }

    /**
     * Обрезает пробелы по краям при создании.
     */
    public function testTrimWhitespace(): void
    {
        $id = CategoryId::fromString('  nutrition  ');

        self::assertSame('nutrition', $id->value);
    }

    /**
     * Пустая строка после обрезки отвергается.
     */
    public function testRejectEmptyString(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CategoryId::fromString('   ');
    }

    /**
     * Пустая строка отвергается.
     */
    public function testRejectBlankString(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CategoryId::fromString('');
    }

    /**
     * Два идентификатора с одинаковым значением равны.
     */
    public function testEqualIdsAreEqual(): void
    {
        $first = CategoryId::fromString('nutrition');
        $second = CategoryId::fromString('nutrition');

        self::assertTrue($first->equals($second));
    }

    /**
     * Два идентификатора с разным значением не равны.
     */
    public function testDifferentIdsAreNotEqual(): void
    {
        $first = CategoryId::fromString('nutrition');
        $second = CategoryId::fromString('merch');

        self::assertFalse($first->equals($second));
    }
}
