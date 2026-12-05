<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет Value Object категории каталога.
 *
 * Категория - узел дерева: у неё есть идентификатор, родитель и флаг
 * скрытости. Родитель может отсутствовать, и это единственный случай
 * в домене, где null оправдан: корневая категория не имеет родителя,
 * поэтому parentId имеет тип ?CategoryId, а неCategoryId без null.
 */
final class CategoryTest extends TestCase
{
    /**
     * Создаёт дочернюю категорию с родителем.
     */
    public function testCreateChildCategory(): void
    {
        $category = new Category(
            id: CategoryId::fromString('protein'),
            parentId: CategoryId::fromString('nutrition')
        );

        self::assertSame('protein', $category->id->value);
        self::assertInstanceOf(CategoryId::class, $category->parentId);
        self::assertSame('nutrition', $category->parentId->value);
        self::assertFalse($category->hidden);
    }

    /**
     * Создаёт корневую категорию: родителя нет, это null.
     */
    public function testCreateRootCategory(): void
    {
        $category = new Category(id: CategoryId::fromString('nutrition'));

        self::assertNull($category->parentId);
        self::assertSame('nutrition', $category->id->value);
    }

    /**
     * Скрытая категория сохраняет флаг: её акция не действует.
     */
    public function testHiddenCategoryKeepsFlag(): void
    {
        $category = new Category(
            id: CategoryId::fromString('vitamins'),
            parentId: CategoryId::fromString('nutrition'),
            hidden: true
        );

        self::assertTrue($category->hidden);
    }
}
