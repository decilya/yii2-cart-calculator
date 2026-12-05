<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Discount\CategoryDiscountResolver;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Tests\Support\FakeCatalogRepository;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * Проверяет политику категорийных скидок.
 *
 * Дерево категорий и акции подаются через дубль репозитория, чтобы
 * тест не зависел от JSON. Проверяются правила из README: максимум
 * между акциями, наследование вниз, скрытая категория выключает свою
 * акцию, товар без категорий не получает скидку, просроченная акция
 * не применяется.
 */
final class CategoryDiscountResolverTest extends TestCase
{
    private DateTimeZone $moscow;

    private ClockInterface $clock;

    /**
     * Инициализирует пояс Москвы и фиксированные часы на середину декабря.
     */
    protected function setUp(): void
    {
        $this->moscow = new DateTimeZone('Europe/Moscow');
        $this->clock = $this->fixedClock('2026-12-15 12:00:00');
    }

    /**
     * Товар в категории с активной акцией получает скидку.
     */
    public function testAppliesPromotionOfOwnCategory(): void
    {
        $resolver = new CategoryDiscountResolver($this->repository(), $this->clock);
        $catalogItem = $this->item([CategoryId::fromString('protein')]);

        $percent = $resolver->resolveForItem($catalogItem, [
            $this->promotion('protein', '10'),
        ]);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('10')));
    }

    /**
     * Скрытая категория выключает свою акцию.
     */
    public function testHiddenCategoryDisablesOwnPromotion(): void
    {
        $resolver = new CategoryDiscountResolver($this->repository(), $this->clock);
        $catalogItem = $this->item([CategoryId::fromString('vitamins')]);

        $percent = $resolver->resolveForItem($catalogItem, [
            $this->promotion('vitamins', '30'),
        ]);

        self::assertNull($percent);
    }

    /**
     * Между акциями разных категорий берётся максимум, не сумма.
     */
    public function testTakesMaxBetweenPromotions(): void
    {
        $resolver = new CategoryDiscountResolver($this->repository(), $this->clock);
        $catalogItem = $this->item([CategoryId::fromString('clothes'), CategoryId::fromString('protein')]);

        $percent = $resolver->resolveForItem($catalogItem, [
            $this->promotion('protein', '10'),
            $this->promotion('clothes', '20'),
        ]);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('20')));
    }

    /**
     * Товар без категорий не получает скидку.
     */
    public function testItemWithoutCategoriesGetsNoDiscount(): void
    {
        $resolver = new CategoryDiscountResolver($this->repository(), $this->clock);
        $catalogItem = $this->item([]);

        $percent = $resolver->resolveForItem($catalogItem, [
            $this->promotion('protein', '10'),
        ]);

        self::assertNull($percent);
    }

    /**
     * Просроченная акция не применяется.
     *
     * @throws \Exception если дата некорректна
     */
    public function testExpiredPromotionIsIgnored(): void
    {
        $resolver = new CategoryDiscountResolver($this->repository(), $this->clock);
        $catalogItem = $this->item([CategoryId::fromString('protein')]);

        $expiredPromotion = new CategoryPromotion(
            categoryId: CategoryId::fromString('protein'),
            percent: Percent::fromString('10'),
            dateFrom: new DateTimeImmutable('2026-11-01 00:00:00', $this->moscow),
            dateTo: new DateTimeImmutable('2026-11-30 23:59:59', $this->moscow)
        );

        $percent = $resolver->resolveForItem($catalogItem, [$expiredPromotion]);

        self::assertNull($percent);
    }

    /**
     * Акция предка наследуется вниз к товару в потомке.
     */
    public function testPromotionInheritsDownToDescendant(): void
    {
        $resolver = new CategoryDiscountResolver($this->repository(), $this->clock);
        $catalogItem = $this->item([CategoryId::fromString('protein')]);

        $percent = $resolver->resolveForItem($catalogItem, [
            $this->promotion('nutrition', '10'),
        ]);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('10')));
    }

    /**
     * Скрытая промежуточная категория не блокирует акцию видимого предка.
     */
    public function testHiddenIntermediateCategoryDoesNotBlockAncestorPromotion(): void
    {
        $resolver = new CategoryDiscountResolver($this->repository(), $this->clock);
        $catalogItem = $this->item([CategoryId::fromString('vitamins')]);

        $percent = $resolver->resolveForItem($catalogItem, [
            $this->promotion('nutrition', '10'),
        ]);

        self::assertNotNull($percent);
        self::assertTrue($percent->equals(Percent::fromString('10')));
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
     *
     * @throws \Exception если дата некорректна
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

    /**
     * Возвращает часы, застывшие на заданном моменте.
     *
     * Фиксированные часы нужны, чтобы политика проверялась детерминированно:
     * без них тест зависел бы от системного времени.
     *
     * @param string $moment момент в формате Y-m-d H:i:s
     *
     * @return ClockInterface часы, отдающие заданный момент
     */
    private function fixedClock(string $moment): ClockInterface
    {
        /** вернем анонимный  класс для теста */
        return new class($moment, $this->moscow) implements ClockInterface {
            private string $moment;

            private DateTimeZone $timezone;

            /**
             * Запоминает момент и пояс для ответа now().
             *
             * @param string $moment застывший момент
             * @param DateTimeZone $timezone пояс момента
             */
            public function __construct(string $moment, DateTimeZone $timezone)
            {
                $this->moment = $moment;
                $this->timezone = $timezone;
            }

            /**
             * Возвращает застывший момент вместо системного времени.
             *
             * @return DateTimeImmutable фиксированный момент
             */
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable($this->moment, $this->timezone);
            }
        };
    }
}
