<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Discount;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Contract\CatalogRepository;
use Dancecolor\Cart\Domain\Contract\DiscountResolver;
use Dancecolor\Cart\Domain\Money\Percent;
use Psr\Clock\ClockInterface;

/**
 * Политика категорийных скидок: максимум между применимыми акциями.
 *
 * Для каждой акции проверяет три условия: срок действия, что категория
 * акции является самой категорией товара или его предком (наследование
 * строго вниз), и что категория акции не скрыта. Из прошедших отбор
 * акций берётся максимум по проценту.
 *
 * Скрытость учитывается только у категории, на которую назначена акция:
 * скрытая категория выключает свою акцию, но не блокирует наследуемую
 * скидку от видимого предка. Это правило из таблицы решений README.
 *
 * Сервис stateless: зависимости приходят через конструктор, промежуточного
 * состояния в полях нет, только ссылки на репозиторий и часы.
 */
final class CategoryDiscountResolver implements DiscountResolver
{
    private CatalogRepository $catalogRepository;

    private ClockInterface $clock;

    /**
     * @param CatalogRepository $catalogRepository репозиторий для обхода дерева категорий
     * @param ClockInterface $clock часы магазина для проверки срока акции
     */
    public function __construct(CatalogRepository $catalogRepository, ClockInterface $clock)
    {
        $this->catalogRepository = $catalogRepository;
        $this->clock = $clock;
    }

    /**
     * Возвращает применимую скидку для товара или null, если акций нет.
     *
     * @param CatalogItem $catalogItem товар, для которого ищем скидку
     * @param CategoryPromotion[] $promotions набор акций категорий
     *
     * @return ?Percent максимальная применимая скидка или null
     */
    public function resolveForItem(CatalogItem $catalogItem, array $promotions): ?Percent
    {
        $now = $this->clock->now();
        $applicablePercent = null;

        foreach ($promotions as $promotion) {
            if (!$promotion->isActiveAt($now)) {
                continue;
            }

            if (!$this->appliesToItem($promotion, $catalogItem)) {
                continue;
            }

            if ($applicablePercent === null || $promotion->percent->greaterThan($applicablePercent)) {
                $applicablePercent = $promotion->percent;
            }
        }

        return $applicablePercent;
    }

    /**
     * Проверяет, что акция относится к товару и не выключена скрытостью.
     *
     * @param CategoryPromotion $promotion проверяемая акция
     * @param CatalogItem $catalogItem товар
     *
     * @return bool true, если акция применима к товару
     */
    private function appliesToItem(CategoryPromotion $promotion, CatalogItem $catalogItem): bool
    {
        $promotionCategory = $this->catalogRepository->findCategoryById($promotion->categoryId);

        // Скрытая категория выключает только свою акцию, товар остаётся в продаже.
        if ($promotionCategory === null || $promotionCategory->hidden) {
            return false;
        }

        foreach ($catalogItem->categoryIds as $categoryId) {
            if ($this->isDescendantOrSelf($promotionCategory->id, $categoryId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Проверяет, что категория лежит в цепочке предков заданной.
     *
     * Обход идёт вверх по parentId: товар принадлежит категории и всем
     * её предкам, поэтому акция предка наследуется вниз.
     *
     * @param CategoryId $ancestorId категория акции
     * @param CategoryId $startId категория товара
     *
     * @return bool true, если ancestorId равен startId или является его предком
     */
    private function isDescendantOrSelf(CategoryId $ancestorId, CategoryId $startId): bool
    {
        $currentId = $startId;

        while ($currentId !== null) {
            if ($currentId->equals($ancestorId)) {
                return true;
            }

            $currentCategory = $this->catalogRepository->findCategoryById($currentId);
            $currentId = $currentCategory?->parentId;
        }

        return false;
    }
}
