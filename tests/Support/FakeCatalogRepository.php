<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Support;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Contract\CatalogRepository;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;

/**
 * Дубль репозитория каталога для доменных тестов.
 *
 * Хранит переданные категории и акции в памяти. Нужен, чтобы политика
 * скидок тестировалась без JSON и файловой системы: домен не должен
 * зависеть от инфраструктуры даже в тестах.
 */
final class FakeCatalogRepository implements CatalogRepository
{
    /**
     * @var Category[] категории, переданные в конструктор
     */
    private array $categories;

    /**
     * @var CategoryPromotion[] акции, переданные в конструктор
     */
    private array $promotions;

    /**
     * Запоминает категории и акции для ответов методов поиска.
     *
     * @param Category[] $categories список категорий дерева
     * @param CategoryPromotion[] $promotions список акций категорий
     */
    public function __construct(array $categories, array $promotions = [])
    {
        $this->categories = $categories;
        $this->promotions = $promotions;
    }

    /**
     * Товары в этом дубле не хранятся: политика скидок их не читает.
     *
     * @param Sku $sku артикул товара
     *
     * @return ?CatalogItem всегда null
     */
    public function findBySku(Sku $sku): ?CatalogItem
    {
        return null;
    }

    /**
     * Возвращает переданные категории списком.
     *
     * @return Category[] список категорий
     */
    public function findAllCategories(): array
    {
        return $this->categories;
    }

    /**
     * Ищет категорию по идентификатору среди переданных.
     *
     * @param CategoryId $id идентификатор категории
     *
     * @return ?Category категория или null, если не найдена
     */
    public function findCategoryById(CategoryId $id): ?Category
    {
        foreach ($this->categories as $category) {
            if ($category->id->equals($id)) {
                return $category;
            }
        }

        return null;
    }

    /**
     * Возвращает переданные акции категорий.
     *
     * @return CategoryPromotion[] список акций
     */
    public function findAllPromotions(): array
    {
        return $this->promotions;
    }
}
