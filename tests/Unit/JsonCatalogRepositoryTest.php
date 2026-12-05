<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Infrastructure\Catalog\JsonCatalogRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет JSON-реализацию репозитория каталога.
 *
 * Тесты создают временный JSON-файл с тестовыми данными,
 * загружают его в репозиторий и проверяют корректность чтения.
 */
final class JsonCatalogRepositoryTest extends TestCase
{
    /**
     * @var string путь до временного файла
     */
    private string $path = '';

    /**
     * Создаёт временный файл под каталог.
     */
    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'catalog');
        if ($path === false) {
            self::fail('Не удалось создать временный файл каталога.');
        }

        $this->path = $path;
    }

    /**
     * Удаляет временный файл.
     */
    protected function tearDown(): void
    {
        if ($this->path !== '' && is_file($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * Находит товар по артикулу.
     */
    public function testFindItemBySku(): void
    {
        $this->writeCatalog('{"items":[{"sku":"WHEY-1KG","title":"Протеин","price":"2490","legal_entity_id":"nutrition","category_ids":["protein"]}]}');

        $repository = new JsonCatalogRepository($this->path);
        $item = $repository->findBySku(Sku::fromString('WHEY-1KG'));

        self::assertNotNull($item);
        self::assertSame('WHEY-1KG', $item->sku->value);
        self::assertSame('Протеин', $item->title);
        self::assertTrue($item->price->equals(\Dancecolor\Cart\Domain\Money\Money::fromString('2490')));
    }

    /**
     * Возвращает null для несуществующего товара.
     */
    public function testReturnsNullForMissingItem(): void
    {
        $this->writeCatalog('{"items":[]}');

        $repository = new JsonCatalogRepository($this->path);
        $item = $repository->findBySku(Sku::fromString('NONEXISTENT'));

        self::assertNull($item);
    }

    /**
     * Возвращает все категории.
     */
    public function testFindAllCategories(): void
    {
        $this->writeCatalog('{"categories":[{"id":"nutrition","parent_id":null},{"id":"protein","parent_id":"nutrition"}]}');

        $repository = new JsonCatalogRepository($this->path);
        $categories = $repository->findAllCategories();

        self::assertCount(2, $categories);
    }

    /**
     * Находит категорию по ID.
     */
    public function testFindCategoryById(): void
    {
        $this->writeCatalog('{"categories":[{"id":"protein","parent_id":"nutrition","hidden":false}]}');

        $repository = new JsonCatalogRepository($this->path);
        $category = $repository->findCategoryById(CategoryId::fromString('protein'));

        self::assertNotNull($category);
        self::assertSame('protein', $category->id->value);
        self::assertInstanceOf(CategoryId::class, $category->parentId);
        self::assertSame('nutrition', $category->parentId->value);
        self::assertFalse($category->hidden);
    }

    /**
     * Загружает скрытую категорию.
     */
    public function testLoadsHiddenCategory(): void
    {
        $this->writeCatalog('{"categories":[{"id":"vitamins","hidden":true}]}');

        $repository = new JsonCatalogRepository($this->path);
        $category = $repository->findCategoryById(CategoryId::fromString('vitamins'));

        self::assertNotNull($category);
        self::assertTrue($category->hidden);
    }

    /**
     * Загружает подарочный товар.
     */
    public function testLoadsGiftItem(): void
    {
        $this->writeCatalog('{"items":[{"sku":"SHAKER-01","title":"Шейкер","price":"0","legal_entity_id":"merch","is_gift":true}]}');

        $repository = new JsonCatalogRepository($this->path);
        $item = $repository->findBySku(Sku::fromString('SHAKER-01'));

        self::assertNotNull($item);
        self::assertTrue($item->isGift);
    }

    /**
     * Падает при недоступном файле.
     */
    public function testThrowsOnUnreadableFile(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new JsonCatalogRepository('/nonexistent/path/catalog.json');
    }

    /**
     * Записывает содержимое во временный файл.
     *
     * @param string $json содержимое файла
     */
    private function writeCatalog(string $json): void
    {
        file_put_contents($this->path, $json);
    }
}
