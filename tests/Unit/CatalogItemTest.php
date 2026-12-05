<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет Value Object товара каталога.
 *
 * Товар - это данные для расчёта: артикул, цена, юрлицо и набор
 * категорий. Тесты убеждаются, что объект сохраняет строгие типы
 * зависимостей и что товар без категорий допустим: отсутствие
 * категории не ошибка данных, просто к нему не применится акция.
 */
final class CatalogItemTest extends TestCase
{
    /**
     * Создаёт товар и проверяет, что поля сохранены как есть.
     */
    public function testCreateItemFromValidData(): void
    {
        $catalogItem = new CatalogItem(
            sku: Sku::fromString('WHEY-1KG'),
            title: 'Сывороточный протеин, 1 кг',
            price: Money::fromString('2490'),
            legalEntityId: LegalEntityId::fromString('nutrition'),
            categoryIds: [CategoryId::fromString('protein')]
        );

        self::assertSame('WHEY-1KG', $catalogItem->sku->value);
        self::assertSame('Сывороточный протеин, 1 кг', $catalogItem->title);
        self::assertTrue($catalogItem->price->equals(Money::fromString('2490')));
        self::assertSame('nutrition', $catalogItem->legalEntityId->value);
        self::assertCount(1, $catalogItem->categoryIds);
        self::assertFalse($catalogItem->isGift);
    }

    /**
     * Товар без категорий создаётся: это валидное состояние.
     */
    public function testItemWithoutCategoriesIsValid(): void
    {
        $catalogItem = new CatalogItem(
            sku: Sku::fromString('SHAKER-01'),
            title: 'Шейкер Dancecolor',
            price: Money::fromString('390'),
            legalEntityId: LegalEntityId::fromString('merch'),
            categoryIds: [],
            isGift: true
        );

        self::assertSame([], $catalogItem->categoryIds);
        self::assertTrue($catalogItem->isGift);
    }

    /**
     * Цена остаётся объектом Money, а не строкой или числом.
     */
    public function testPriceKeepsMoneyType(): void
    {
        $catalogItem = new CatalogItem(
            sku: Sku::fromString('CREATINE-300'),
            title: 'Креатин моногидрат, 300 г',
            price: Money::fromString('990'),
            legalEntityId: LegalEntityId::fromString('nutrition'),
            categoryIds: [CategoryId::fromString('nutrition')]
        );

        self::assertInstanceOf(Money::class, $catalogItem->price);
    }

    /**
     * Юрлицо остаётся объектом LegalEntityId.
     */
    public function testLegalEntityKeepsTypedValue(): void
    {
        $catalogItem = new CatalogItem(
            sku: Sku::fromString('TSHIRT-M'),
            title: 'Футболка Dancecolor, M',
            price: Money::fromString('1490'),
            legalEntityId: LegalEntityId::fromString('merch'),
            categoryIds: [CategoryId::fromString('clothes')]
        );

        self::assertInstanceOf(LegalEntityId::class, $catalogItem->legalEntityId);
    }
}
