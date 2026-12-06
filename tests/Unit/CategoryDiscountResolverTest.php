<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Contract\DiscountResolver;
use Dancecolor\Cart\Domain\Discount\CategoryDiscountResolver;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Tests\Support\FakeCatalogRepository;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет политику категорийных скидок.
 *
 * Дерево категорий и акции подаются через дубль репозитория, чтобы
 * тест не зависел от JSON. Проверяются правила из README: максимум
 * между акциями, наследование вниз, скрытая категория выключает свою
 * акцию, товар без категорий не получает скидку, просроченная акция
 * не применяется.
 *
 * Момент проверки фиксирован в setUp, чтобы все тесты использовали
 * одно и то же время — это гарантирует детерминированность.
 */
final class CategoryDiscountResolverTest extends TestCase
{
    private DateTimeZone $moscow;

    private DateTimeImmutable $now;

    private DiscountResolver $resolver;


    /**
     * Инициализирует пояс Москвы, фиксированный момент и резолвер.
     * @throws \Exception
     */
    protected function setUp(): void
    {
        $this->moscow = new DateTimeZone('Europe/Moscow');
        $this->now = new DateTimeImmutable('2026-12-15 12:00:00', $this->moscow);
        $this->resolver = new CategoryDiscountResolver($this->repository());
    }

    /**
     * Товар в категории с активной акцией получает скидку.
     */
    public function testAppliesPromotionOfOwnCategory(): void
    {
        $catalogItem = $this->item([CategoryId::fromString('protein')]);

        $percent = $this->resolver->resolveForItem($catalogItem, [
            $this->promotion('protein', '10'),
        ], $this->now);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('10')));
    }

    /**
     * Скрытая категория выключает свою акцию.
     */
    public function testHiddenCategoryDisablesOwnPromotion(): void
    {
        $catalogItem = $this->item([CategoryId::fromString('vitamins')]);

        $percent = $this->resolver->resolveForItem($catalogItem, [
            $this->promotion('vitamins', '30'),
        ], $this->now);

        self::assertNull($percent);
    }

    /**
     * Между акциями разных категорий берётся максимум, не сумма.
     */
    public function testTakesMaxBetweenPromotions(): void
    {
        $catalogItem = $this->item([CategoryId::fromString('clothes'), CategoryId::fromString('protein')]);

        $percent = $this->resolver->resolveForItem($catalogItem, [
            $this->promotion('protein', '10'),
            $this->promotion('clothes', '20'),
        ], $this->now);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('20')));
    }

    /**
     * Товар без категорий не получает скидку.
     */
    public function testItemWithoutCategoriesGetsNoDiscount(): void
    {
        $catalogItem = $this->item([]);

        $percent = $this->resolver->resolveForItem($catalogItem, [
            $this->promotion('protein', '10'),
        ], $this->now);

        self::assertNull($percent);
    }

    /**
     * Просроченная акция не применяется.
     */
    public function testExpiredPromotionIsIgnored(): void
    {
        $catalogItem = $this->item([CategoryId::fromString('protein')]);

        $expiredPromotion = new CategoryPromotion(
            categoryId: CategoryId::fromString('protein'),
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-11-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-11-30 23:59:59', $this->moscow)
        );

        $percent = $this->resolver->resolveForItem($catalogItem, [$expiredPromotion], $this->now);

        self::assertNull($percent);
    }

    /**
     * Акция предка наследуется вниз к товару в потомке.
     */
    public function testPromotionInheritsDownToDescendant(): void
    {
        $catalogItem = $this->item([CategoryId::fromString('protein')]);

        $percent = $this->resolver->resolveForItem($catalogItem, [
            $this->promotion('nutrition', '10'),
        ], $this->now);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('10')));
    }

    /**
     * Скрытая промежуточная категория не блокирует акцию видимого предка.
     */
    public function testHiddenIntermediateCategoryDoesNotBlockAncestorPromotion(): void
    {
        $catalogItem = $this->item([CategoryId::fromString('vitamins')]);

        $percent = $this->resolver->resolveForItem($catalogItem, [
            $this->promotion('nutrition', '10'),
        ], $this->now);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('10')));
    }

    /**
     * Регрессия: циклическая ссылка parent_id обнаруживается при обходе
     * и бросает LogicException, а не зацикливает расчёт.
     */
    public function testCyclicParentReferenceThrows(): void
    {
        $repository = new FakeCatalogRepository(
            categories: [
                new Category(id: CategoryId::fromString('nutrition')),
                new Category(id: CategoryId::fromString('a'), parentId: CategoryId::fromString('b')),
                new Category(id: CategoryId::fromString('b'), parentId: CategoryId::fromString('a')),
            ]
        );
        $resolver = new CategoryDiscountResolver($repository);
        $catalogItem = $this->item([CategoryId::fromString('a')]);

        $this->expectException(LogicException::class);

        $resolver->resolveForItem($catalogItem, [$this->promotion('nutrition', '10')], $this->now);
    }

    /**
     * Собирает дубль репозитория с деревом категорий из фикстур.
     *
     * @return FakeCatalogRepository дубль с деревом nutrition/protein/vitamins/merch/clothes
     */
    private function repository(): FakeCatalogRepository
    {
        return new FakeCatalogRepository(
            categories: [
                new Category(id: CategoryId::fromString('nutrition')),
                new Category(id: CategoryId::fromString('protein'), parentId: CategoryId::fromString('nutrition')),
                new Category(id: CategoryId::fromString('vitamins'), parentId: CategoryId::fromString('nutrition'), hidden: true),
                new Category(id: CategoryId::fromString('merch')),
                new Category(id: CategoryId::fromString('clothes'), parentId: CategoryId::fromString('merch')),
            ]
        );
    }

    /**
     * Создаёт товар с заданными категориями.
     *
     * @param CategoryId[] $categoryIds категории товара
     *
     * @return CatalogItem товар для проверки политики
     */
    private function item(array $categoryIds): CatalogItem
    {
        return new CatalogItem(
            sku: Sku::fromString('WHEY-1KG'),
            title: 'Сывороточный протеин, 1 кг',
            price: Money::fromString('2490'),
            legalEntityId: LegalEntityId::fromString('nutrition'),
            categoryIds: $categoryIds
        );
    }

    /**
     * Создаёт акцию категории на декабрь 2026.
     *
     * @param string $categoryId идентификатор категории акции
     * @param string $percent процент скидки
     *
     * @return CategoryPromotion активная на момент часов акция
     */
    private function promotion(string $categoryId, string $percent): CategoryPromotion
    {
        return new CategoryPromotion(
            categoryId: CategoryId::fromString($categoryId),
            percent: Percent::fromString($percent),
            dateFrom: new DateTimeImmutable('2026-12-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-12-31 23:59:59', $this->moscow)
        );
    }
}
