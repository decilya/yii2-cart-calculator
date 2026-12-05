<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\Sku;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет Value Object артикула товара.
 *
 * Sku - строгий тип вместо сырой строки: пустые значения запрещены,
 * пробелы по краям нормализуются, сравнение идёт по значению.
 */
final class SkuTest extends TestCase
{
    /**
     * Создаёт артикул из валидной строки.
     */
    public function testCreateFromValidString(): void
    {
        $sku = Sku::fromString('WHEY-1KG');

        self::assertSame('WHEY-1KG', $sku->value);
    }

    /**
     * Обрезает пробелы по краям при создании.
     */
    public function testTrimWhitespace(): void
    {
        $sku = Sku::fromString('  WHEY-1KG  ');

        self::assertSame('WHEY-1KG', $sku->value);
    }

    /**
     * Пустая строка после обрезки отвергается.
     */
    public function testRejectEmptyString(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Sku::fromString('   ');
    }

    /**
     * Пустая строка отвергается.
     */
    public function testRejectBlankString(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Sku::fromString('');
    }

    /**
     * Два артикула с одинаковым значением равны.
     */
    public function testEqualSkusAreEqual(): void
    {
        $first = Sku::fromString('WHEY-1KG');
        $second = Sku::fromString('WHEY-1KG');

        self::assertTrue($first->equals($second));
    }

    /**
     * Два артикула с разным значением не равны.
     */
    public function testDifferentSkusAreNotEqual(): void
    {
        $first = Sku::fromString('WHEY-1KG');
        $second = Sku::fromString('CREATINE-300');

        self::assertFalse($first->equals($second));
    }
}
