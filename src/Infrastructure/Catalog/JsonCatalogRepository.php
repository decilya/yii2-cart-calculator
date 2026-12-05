<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Infrastructure\Catalog;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Contract\CatalogRepository;
use Dancecolor\Cart\Domain\Money\Money;
use InvalidArgumentException;

/**
 * JSON-реализация репозитория каталога.
 *
 * Читает данные из файла catalog.json и преобразует их в доменные объекты.
 * Файл загружается один раз при создании репозитория, чтобы не читать
 * диск при каждом запросе. В тестах можно подменить путь на временный файл.
 *
 * Это инфраструктурный слой, он знает про JSON и файловую систему,
 * но домен остаётся чистым.
 */
final class JsonCatalogRepository implements CatalogRepository
{
    /**
     * @var CatalogItem[] товары, индексированные по артикулу
     */
    private array $items = [];

    /**
     * @var \Dancecolor\Cart\Domain\Discount\CategoryPromotion[] акции, индексированные порядком
     */
    private array $promotions = [];

    /**
     * @var Category[] категории, индексированные по ID
     */
    private array $categories = [];

    /**
     * Создаёт репозиторий и загружает данные из файла.
     *
     * @param string $path путь до файла catalog.json
     *
     * @throws InvalidArgumentException если файл не читается или структура неверна
     */
    public function __construct(string $path)
    {
        $this->load($path);
    }

    /**
     * Читает файл и парсит данные.
     *
     * @param string $path путь до файла
     *
     * @throws InvalidArgumentException если файл не читается
     * @throws \JsonException
     */
    private function load(string $path): void
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new InvalidArgumentException('Не удалось прочитать файл каталога: ' . $path);
        }

        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Файл каталога должен содержать JSON-объект.');
        }

        $this->loadCategories($data);
        $this->loadItems($data);
        $this->loadPromotions($data);
    }

    /**
     * Загружает категории из массива данных.
     *
     * @param array<array-key, mixed> $data разобранный JSON
     */
    private function loadCategories(array $data): void
    {
        if (!isset($data['categories']) || !is_array($data['categories'])) {
            return;
        }

        foreach ($data['categories'] as $categoryData) {
            if (!is_array($categoryData)) {
                continue;
            }

            $id = CategoryId::fromString($categoryData['id'] ?? '');
            $parentId = isset($categoryData['parent_id'])
                ? CategoryId::fromString($categoryData['parent_id'])
                : null;
            $hidden = (bool)($categoryData['hidden'] ?? false);

            $category = new Category($id, $parentId, $hidden);
            $this->categories[$category->id->value] = $category;
        }
    }

    /**
     * Загружает товары из массива данных.
     *
     * @param array<array-key, mixed> $data разобранный JSON
     */
    private function loadItems(array $data): void
    {
        if (!isset($data['items']) || !is_array($data['items'])) {
            return;
        }

        foreach ($data['items'] as $itemData) {
            if (!is_array($itemData)) {
                continue;
            }

            $sku = Sku::fromString($itemData['sku'] ?? '');
            $title = (string)($itemData['title'] ?? '');
            $price = Money::fromString((string)($itemData['price'] ?? '0'));
            $legalEntityId = LegalEntityId::fromString($itemData['legal_entity_id'] ?? '');
            $isGift = (bool)($itemData['is_gift'] ?? false);

            $categoryIds = [];
            if (isset($itemData['category_ids']) && is_array($itemData['category_ids'])) {
                foreach ($itemData['category_ids'] as $categoryId) {
                    $categoryIds[] = CategoryId::fromString((string)$categoryId);
                }
            }

            $item = new CatalogItem($sku, $title, $price, $legalEntityId, $categoryIds, $isGift);
            $this->items[$item->sku->value] = $item;
        }
    }

    /**
     * Загружает акции категорий из массива данных.
     *
     * @param array<array-key, mixed> $parsedCatalog разобранный JSON
     * @throws \Exception
     */
    private function loadPromotions(array $parsedCatalog): void
    {
        if (!isset($parsedCatalog['category_promotions']) || !is_array($parsedCatalog['category_promotions'])) {
            return;
        }

        $moscow = new \DateTimeZone('Europe/Moscow');

        foreach ($parsedCatalog['category_promotions'] as $promotionEntry) {
            if (!is_array($promotionEntry)) {
                continue;
            }

            $this->promotions[] = new \Dancecolor\Cart\Domain\Discount\CategoryPromotion(
                categoryId: CategoryId::fromString($promotionEntry['category_id'] ?? ''),
                percent: \Dancecolor\Cart\Domain\Money\Percent::fromString((string)($promotionEntry['percent'] ?? '0')),
                dateFrom: new \DateTimeImmutable($promotionEntry['date_from'] . ' 00:00:00', $moscow),
                dateTo: new \DateTimeImmutable($promotionEntry['date_to'] . ' 23:59:59', $moscow)
            );
        }
    }

    /**
     * Ищет товар по артикулу.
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
     * Возвращает все категории каталога.
     *
     * @return Category[] список категорий
     */
    public function findAllCategories(): array
    {
        return array_values($this->categories);
    }

    /**
     * Ищет категорию по идентификатору.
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
     * Возвращает все акции категорий каталога.
     *
     * @return \Dancecolor\Cart\Domain\Discount\CategoryPromotion[] список акций
     */
    public function findAllPromotions(): array
    {
        return $this->promotions;
    }
}
