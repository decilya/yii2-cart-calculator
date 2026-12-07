<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Infrastructure\Catalog;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Contract\CatalogRepository;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * JSON-реализация репозитория каталога.
 *
 * Файл читается один раз при создании. Любая некорректная запись —
 * ошибка конфигурации и падает сразу: отсутствующая цена, число вместо
 * строки, битая дата не подменяются нулями и пустыми строками.
 * Часовой пояс приходит из настроек через конструктор, а не зашит в код.
 * Контракт ошибок один: InvalidArgumentException, битый JSON оборачивается.
 */
final class JsonCatalogRepository implements CatalogRepository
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
     * @var CategoryPromotion[] список акций категорий
     */
    private array $promotions = [];

    /**
     * @var DateTimeZone пояс магазина, в нём разбираются даты акций
     */
    private DateTimeZone $timezone;

    /**
     * Создаёт репозиторий: проверяет пояс и загружает файл каталога.
     *
     * @param string $path путь до catalog.json
     * @param string $timezone идентификатор пояса из настроек
     *
     * @throws InvalidArgumentException если пояс, файл или структура неверны
     */
    public function __construct(string $path, string $timezone)
    {
        try {
            $this->timezone = new DateTimeZone($timezone);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Некорректный часовой пояс каталога: ' . $timezone, 0, $exception);
        }

        $this->load($path);
    }

    /**
     * Читает файл и разбирает три обязательные секции.
     *
     * @param string $path путь до файла
     *
     * @throws InvalidArgumentException если файл не читается или структура неверна
     */
    private function load(string $path): void
    {
        // is_file + is_readable отсекают отсутствующий путь, каталог вместо файла
        // и запрещённые права без PHP-warning. Проверка false остаётся на гонку:
        // файл могут удалить между проверкой и чтением.
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Не удалось прочитать файл каталога: ' . $path);
        }

        $fileContents = file_get_contents($path);
        if ($fileContents === false) {
            throw new InvalidArgumentException('Не удалось прочитать файл каталога: ' . $path);
        }

        try {
            $parsedCatalog = json_decode($fileContents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(
                'Файл каталога не является валидным JSON: ' . $exception->getMessage(),
                0,
                $exception
            );
        }

        if (!is_array($parsedCatalog)) {
            throw new InvalidArgumentException('Файл каталога должен содержать JSON-объект.');
        }

        $this->loadCategories($this->requireArray($parsedCatalog, 'categories'));
        $this->loadItems($this->requireArray($parsedCatalog, 'items'));
        $this->loadPromotions($this->requireArray($parsedCatalog, 'category_promotions'));
        $this->validateReferences();
    }

    /**
     * Разбирает категории. parent_id: null легален (корень), поэтому array_key_exists.
     *
     * @param array<array-key, mixed> $categoryEntries секция categories
     *
     * @throws InvalidArgumentException если запись не объект или поля неверны
     */
    private function loadCategories(array $categoryEntries): void
    {
        foreach ($categoryEntries as $position => $categoryEntry) {
            if (!is_array($categoryEntry)) {
                throw new InvalidArgumentException('Запись категории должна быть объектом, позиция ' . $position);
            }

            try {
                $categoryId = CategoryId::fromString($this->requireString($categoryEntry, 'id'));
                $parentId = array_key_exists('parent_id', $categoryEntry) && $categoryEntry['parent_id'] !== null
                    ? CategoryId::fromString($this->requireString($categoryEntry, 'parent_id'))
                    : null;
                $hidden = array_key_exists('hidden', $categoryEntry)
                    ? $this->requireBool($categoryEntry, 'hidden')
                    : false;

                $category = new Category($categoryId, $parentId, $hidden);
                if (isset($this->categories[$category->id->value])) {
                    throw new InvalidArgumentException('Дубликат идентификатора категории: ' . $category->id->value);
                }
                $this->categories[$category->id->value] = $category;
            } catch (Throwable $exception) {
                throw new InvalidArgumentException(
                    'Некорректная запись категории на позиции ' . $position . ': ' . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }
    }

    /**
     * Разбирает товары. Цена обязательна и только строкой: число в JSON
     * и отсутствующий ключ — ошибка, а не нулевая цена.
     *
     * @param array<array-key, mixed> $catalogEntries секция items
     *
     * @throws InvalidArgumentException если запись не объект или поля неверны
     */
    private function loadItems(array $catalogEntries): void
    {
        foreach ($catalogEntries as $position => $catalogEntry) {
            if (!is_array($catalogEntry)) {
                throw new InvalidArgumentException('Запись товара должна быть объектом, позиция ' . $position);
            }

            try {
                $title = $this->requireString($catalogEntry, 'title');
                if (trim($title) === '') {
                    throw new InvalidArgumentException('Название товара не может быть пустым.');
                }

                $categoryIds = [];
                foreach ($this->requireArray($catalogEntry, 'category_ids') as $categoryIdValue) {
                    if (!is_string($categoryIdValue)) {
                        throw new InvalidArgumentException('Идентификатор категории товара должен быть строкой.');
                    }
                    $categoryIds[] = CategoryId::fromString($categoryIdValue);
                }

                // Цена — деньги: на входе максимум копейки (два знака).
                // Шесть знаков Money — для промежуточных вычислений, не для цен.
                $price = $this->requireString($catalogEntry, 'price');
                if (preg_match('/^\d+(\.\d{1,2})?$/', $price) !== 1) {
                    throw new InvalidArgumentException(
                        'Цена товара должна быть строкой с максимум двумя знаками после запятой: ' . $price
                    );
                }

                $catalogItem = new CatalogItem(
                    Sku::fromString($this->requireString($catalogEntry, 'sku')),
                    $title,
                    Money::fromString($price),
                    LegalEntityId::fromString($this->requireString($catalogEntry, 'legal_entity_id')),
                    $categoryIds,
                    array_key_exists('is_gift', $catalogEntry) ? $this->requireBool($catalogEntry, 'is_gift') : false
                );
                if (isset($this->items[$catalogItem->sku->value])) {
                    throw new InvalidArgumentException('Дубликат артикула товара: ' . $catalogItem->sku->value);
                }
                $this->items[$catalogItem->sku->value] = $catalogItem;
            } catch (Throwable $exception) {
                throw new InvalidArgumentException(
                    'Некорректная запись товара на позиции ' . $position . ': ' . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }
    }

    /**
     * Разбирает акции категорий. Даты обязательны, формат Y-m-d,
     * несуществующие даты (2026-02-30) отвергаются, а не перекатываются.
     *
     * @param array<array-key, mixed> $promotionEntries секция category_promotions
     *
     * @throws InvalidArgumentException если запись не объект или поля неверны
     */
    private function loadPromotions(array $promotionEntries): void
    {
        foreach ($promotionEntries as $position => $promotionEntry) {
            if (!is_array($promotionEntry)) {
                throw new InvalidArgumentException('Запись акции должна быть объектом, позиция ' . $position);
            }

            try {
                $dateTo = $this->parseDate($promotionEntry, 'date_to')->setTime(23, 59, 59);

                $this->promotions[] = new CategoryPromotion(
                    CategoryId::fromString($this->requireString($promotionEntry, 'category_id')),
                    Percent::fromString($this->requireString($promotionEntry, 'percent')),
                    $this->parseDate($promotionEntry, 'date_from'),
                    $dateTo
                );
            } catch (Throwable $exception) {
                throw new InvalidArgumentException(
                    'Некорректная запись акции на позиции ' . $position . ': ' . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }
    }

    /**
     * Разбирает дату в полночь заданного пояса. Символ ! сбрасывает время,
     * getLastErrors отсекает переполнения вроде 13-го месяца.
     *
     * @param array<array-key, mixed> $source запись акции
     * @param string $key имя ключа даты
     *
     * @return DateTimeImmutable полночь даты в поясе магазина
     *
     * @throws InvalidArgumentException если ключ не строка или дата невалидна
     */
    private function parseDate(array $source, string $key): DateTimeImmutable
    {
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $this->requireString($source, $key), $this->timezone);
        $parseErrors = DateTimeImmutable::getLastErrors();

        if ($parsedDate === false || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))) {
            throw new InvalidArgumentException('Дата должна быть валидной строкой Y-m-d: ' . $key);
        }

        return $parsedDate;
    }

    /**
     * Обязательный строковый ключ. null здесь не легален, поэтому isset.
     *
     * @param array<array-key, mixed> $source разобранный объект
     * @param string $key имя ключа
     *
     * @return string значение ключа
     *
     * @throws InvalidArgumentException если ключ отсутствует или не строка
     */
    private function requireString(array $source, string $key): string
    {
        if (!isset($source[$key]) || !is_string($source[$key])) {
            throw new InvalidArgumentException('Ключ каталога должен быть строкой: ' . $key);
        }

        return $source[$key];
    }

    /**
     * Обязательный ключ-объект (или список записей).
     *
     * @param array<array-key, mixed> $source разобранный объект
     * @param string $key имя ключа
     *
     * @return array<array-key, mixed> вложенный массив
     *
     * @throws InvalidArgumentException если ключ отсутствует или не массив
     */
    private function requireArray(array $source, string $key): array
    {
        if (!isset($source[$key]) || !is_array($source[$key])) {
            throw new InvalidArgumentException('Ключ каталога должен быть массивом: ' . $key);
        }

        return $source[$key];
    }

    /**
     * Обязательный булев ключ, строки "true"/"1" не приводятся молча.
     *
     * @param array<array-key, mixed> $source разобранный объект
     * @param string $key имя ключа
     *
     * @return bool значение ключа
     *
     * @throws InvalidArgumentException если ключ не булев
     */
    private function requireBool(array $source, string $key): bool
    {
        if (!isset($source[$key]) || !is_bool($source[$key])) {
            throw new InvalidArgumentException('Ключ каталога должен быть булевым: ' . $key);
        }

        return $source[$key];
    }

    /**
     * Проверяет ссылочную целостность: категории товаров, родители категорий
     * и категории акций должны существовать, дерево родителей — без циклов.
     * Битая ссылка и цикл — ошибка конфигурации, падает при загрузке.
     *
     * @return void
     *
     * @throws InvalidArgumentException если ссылка битая или дерево родителей циклично
     */
    private function validateReferences(): void
    {
        foreach ($this->categories as $category) {
            if ($category->parentId !== null && !isset($this->categories[$category->parentId->value])) {
                throw new InvalidArgumentException(
                    'Категория ссылается на несуществующего родителя: ' . $category->parentId->value
                );
            }
        }

        // Цикл parent_id — такая же ошибка конфигурации, как битая ссылка:
        // падает при загрузке, а не LogicException'ом резолвера уже на запросе.
        foreach ($this->categories as $category) {
            $visited = [];
            $current = $category;
            while ($current !== null) {
                $key = $current->id->value;
                if (isset($visited[$key])) {
                    throw new InvalidArgumentException(
                        'Циклическая ссылка parent_id в дереве категорий: ' . $key
                    );
                }
                $visited[$key] = true;
                $current = $current->parentId !== null
                    ? ($this->categories[$current->parentId->value] ?? null)
                    : null;
            }
        }

        foreach ($this->items as $catalogItem) {
            foreach ($catalogItem->categoryIds as $categoryId) {
                if (!isset($this->categories[$categoryId->value])) {
                    throw new InvalidArgumentException(
                        'Товар ссылается на несуществующую категорию: ' . $categoryId->value
                    );
                }
            }
        }

        foreach ($this->promotions as $promotion) {
            if (!isset($this->categories[$promotion->categoryId->value])) {
                throw new InvalidArgumentException(
                    'Акция ссылается на несуществующую категорию: ' . $promotion->categoryId->value
                );
            }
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
     * Возвращает все акции категорий.
     *
     * @return CategoryPromotion[] список акций
     */
    public function findAllPromotions(): array
    {
        return $this->promotions;
    }
}
