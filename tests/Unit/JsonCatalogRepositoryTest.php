<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Infrastructure\Catalog\JsonCatalogRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет JSON-репозиторий каталога.
 *
 * Регрессии на красные линии: число вместо строки цены и отсутствующая
 * цена отвергаются, а не становятся нулём; битая дата акции падает
 * при загрузке. Пустые секции легальны, отсутствующие — нет.
 */
final class JsonCatalogRepositoryTest extends TestCase
{
    /**
     * @var string путь до временного файла каталога
     */
    private string $path;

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
        if (isset($this->path) && is_file($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * Находит товар по артикулу, цена остаётся Money.
     */
    public function testFindItemBySku(): void
    {
        $this->writeCatalog('{"categories":[{"id":"protein","parent_id":null}],"category_promotions":[],"items":[{"sku":"WHEY-1KG","title":"Протеин","price":"2490","legal_entity_id":"nutrition","category_ids":["protein"]}]}');

        $catalogItem = $this->repository()->findBySku(Sku::fromString('WHEY-1KG'));

        self::assertNotNull($catalogItem);
        self::assertSame('WHEY-1KG', $catalogItem->sku->value);
        self::assertTrue($catalogItem->price->equals(Money::fromString('2490')));
    }

    /**
     * Несуществующий товар — null, это семантика поиска.
     */
    public function testReturnsNullForMissingItem(): void
    {
        $this->writeCatalog('{"categories":[],"category_promotions":[],"items":[]}');

        self::assertNull($this->repository()->findBySku(Sku::fromString('NONEXISTENT')));
    }

    /**
     * Регрессия: числовая цена в JSON отвергается, деньги только строкой.
     */
    public function testNumericPriceIsRejected(): void
    {
        $this->writeCatalog('{"categories":[],"category_promotions":[],"items":[{"sku":"WHEY-1KG","title":"Протеин","price":2490,"legal_entity_id":"nutrition","category_ids":[]}]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия: отсутствующая цена — ошибка конфигурации, не ноль.
     */
    public function testMissingPriceIsRejected(): void
    {
        $this->writeCatalog('{"categories":[],"category_promotions":[],"items":[{"sku":"WHEY-1KG","title":"Протеин","legal_entity_id":"nutrition","category_ids":[]}]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия: отсутствующая дата акции падает при загрузке.
     */
    public function testMissingPromotionDateIsRejected(): void
    {
        $this->writeCatalog('{"categories":[],"items":[],"category_promotions":[{"category_id":"protein","percent":"10","date_to":"2026-12-31"}]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия: несуществующая дата 2026-02-30 отвергается.
     */
    public function testImpossiblePromotionDateIsRejected(): void
    {
        $this->writeCatalog('{"categories":[],"items":[],"category_promotions":[{"category_id":"protein","percent":"10","date_from":"2026-02-30","date_to":"2026-12-31"}]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Отсутствующая секция — ошибка конфигурации.
     */
    public function testMissingSectionIsRejected(): void
    {
        $this->writeCatalog('{"items":[]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия: битый JSON — InvalidArgumentException, а не голый JsonException:
     * контракт загрузчика один, ошибка конфигурации видна сразу.
     */
    public function testMalformedJsonIsRejected(): void
    {
        $this->writeCatalog('{invalid');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Категории и скрытая категория читаются, parent_id null легален.
     */
    public function testFindCategoryById(): void
    {
        $this->writeCatalog('{"items":[],"category_promotions":[],"categories":[{"id":"nutrition","parent_id":null},{"id":"protein","parent_id":"nutrition","hidden":false},{"id":"vitamins","parent_id":"nutrition","hidden":true}]}');

        $repository = $this->repository();
        $category = $repository->findCategoryById(CategoryId::fromString('protein'));

        self::assertNotNull($category);
        self::assertSame('nutrition', $category->parentId?->value);
        self::assertCount(3, $repository->findAllCategories());
        self::assertTrue($repository->findCategoryById(CategoryId::fromString('vitamins'))?->hidden);
    }

    /**
     * Подарочный товар читается с флагом.
     */
    public function testLoadsGiftItem(): void
    {
        $this->writeCatalog('{"categories":[],"category_promotions":[],"items":[{"sku":"SHAKER-01","title":"Шейкер","price":"390","legal_entity_id":"merch","category_ids":[],"is_gift":true}]}');

        self::assertTrue($this->repository()->findBySku(Sku::fromString('SHAKER-01'))?->isGift);
    }

    /**
     * Акции читаются списком.
     */
    public function testLoadsPromotions(): void
    {
        $this->writeCatalog('{"categories":[{"id":"protein","parent_id":null}],"items":[],"category_promotions":[{"category_id":"protein","percent":"10","date_from":"2026-12-01","date_to":"2026-12-31"}]}');

        self::assertCount(1, $this->repository()->findAllPromotions());
    }

    /**
     * Недоступный файл — ошибка конфигурации.
     */
    public function testThrowsOnUnreadableFile(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new JsonCatalogRepository('/nonexistent/path/catalog.json', 'Europe/Moscow');
    }

    /**
     * Регрессия: товар, ссылающийся на несуществующую категорию,
     * отвергается на загрузке (ссылочная целостность).
     */
    public function testDanglingCategoryReferenceIsRejected(): void
    {
        $this->writeCatalog('{"categories":[],"category_promotions":[],"items":[{"sku":"WHEY-1KG","title":"Протеин","price":"2490","legal_entity_id":"nutrition","category_ids":["ghost"]}]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия ревью: цикл parent_id — ошибка конфигурации, падает
     * при загрузке, а не LogicException'ом резолвера уже на запросе.
     */
    public function testCyclicParentReferenceIsRejectedOnLoad(): void
    {
        $this->writeCatalog('{"categories":[{"id":"a","parent_id":"b"},{"id":"b","parent_id":"a"}],"category_promotions":[],"items":[]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия ревью: категория — родитель самой себе, цикл длины 1,
     * отвергается при загрузке.
     */
    public function testSelfParentReferenceIsRejectedOnLoad(): void
    {
        $this->writeCatalog('{"categories":[{"id":"a","parent_id":"a"}],"category_promotions":[],"items":[]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия: цена с дробью мельче копейки — ошибка конфигурации.
     * Деньги на входе максимум с двумя знаками, шесть знаков Money — для расчёта.
     */
    public function testSubKopeckPriceIsRejected(): void
    {
        $this->writeCatalog('{"categories":[],"category_promotions":[],"items":[{"sku":"WHEY-1KG","title":"Протеин","price":"949.055","legal_entity_id":"nutrition","category_ids":[]}]}');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Цена с двумя знаками (копейки) легальна и доходит до Money без потерь.
     */
    public function testTwoDecimalPriceIsAccepted(): void
    {
        $this->writeCatalog('{"categories":[],"category_promotions":[],"items":[{"sku":"WHEY-1KG","title":"Протеин","price":"949.05","legal_entity_id":"nutrition","category_ids":[]}]}');

        $catalogItem = $this->repository()->findBySku(Sku::fromString('WHEY-1KG'));

        self::assertNotNull($catalogItem);
        self::assertTrue($catalogItem->price->equals(Money::fromString('949.05')));
    }

    /**
     * Собирает репозиторий с поясом магазина.
     *
     * @return JsonCatalogRepository репозиторий над временным файлом
     */
    private function repository(): JsonCatalogRepository
    {
        return new JsonCatalogRepository($this->path, 'Europe/Moscow');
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
