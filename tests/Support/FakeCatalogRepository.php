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
 * Хранит переданные товары, категории и акции в памяти. Нужен, чтобы
 * политики и калькулятор тестировались без JSON и файловой системы:
 * домен не должен зависеть от инфраструктуры даже в тестах.
 */
final class FakeCatalogRepository implements CatalogRepository
{
    /**
     * @var CatalogItem[] товары, индексированные по артикулу
     */
    private array $items = [];

    /**
     * @var Category[] категории, индексированные по идентификатору
     */
    private array $categories = [];

    /**
     * @var CategoryPromotion[] акции, переданные в конструктор
     */
    private array $promotions = [];

    /**
     * Запоминает каталог для ответов методов поиска.
     *
     * @param CatalogItem[] $items список товаров
     * @param Category[] $categories список категорий
     * @param CategoryPromotion[] $promotions список акций
     */
    public function __construct(array $items = [], array $categories = [], array $promotions = [])
    {
        foreach ($items as $item) {
            $this->items[$item->sku->value] = $item;
        }
        foreach ($categories as $category) {
            $this->categories[$category->id->value] = $category;
        }
        $this->promotions = $promotions;
    }

    /**
     * Ищет товар по артикулу среди переданных.
     *
     * @param Sku $sku артикул товара
     *
     * @return ?CatalogItem товар или null, если не найден
     */
    public function findBySku(Sku $sku): ?CatalogItem
    {
        return $this->items[$sku->value] ?? null;
    }

    /**
     * Возвращает переданные категории списком.
     *
     * @return Category[] список категорий
     */
    public function findAllCategories(): array
    {
        return array_values($this->categories);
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
        return $this->categories[$id->value] ?? null;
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
