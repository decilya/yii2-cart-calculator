<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Discount;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Contract\CatalogRepository;
use Dancecolor\Cart\Domain\Contract\DiscountResolver;
use Dancecolor\Cart\Domain\Money\Percent;
use DateTimeImmutable;
use LogicException;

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
 * Момент проверки передаётся параметром, а не берётся из часов внутри:
 * это гарантирует детерминированность расчёта одной корзины даже на
 * границе суток акции. Сервис stateless: зависимости приходят через
 * конструктор, промежуточного состояния в полях нет.
 */
final class CategoryDiscountResolver implements DiscountResolver
{
    /**
     * @var CatalogRepository репозиторий для обхода дерева категорий
     */
    private CatalogRepository $catalogRepository;

    /**
     * @param CatalogRepository $catalogRepository репозиторий для обхода дерева категорий
     */
    public function __construct(CatalogRepository $catalogRepository)
    {
        $this->catalogRepository = $catalogRepository;
    }

    /**
     * Возвращает применимую скидку для товара или null, если акций нет.
     *
     * @param CatalogItem $catalogItem товар, для которого ищем скидку
     * @param CategoryPromotion[] $promotions набор акций категорий
     * @param DateTimeImmutable $now момент проверки (один на весь расчёт корзины)
     *
     * @return ?Percent максимальная применимая скидка или null
     */
    public function resolveForItem(CatalogItem $catalogItem, array $promotions, DateTimeImmutable $now): ?Percent
    {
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
        $visited = [];

        while ($currentId !== null) {
            if (isset($visited[$currentId->value])) {
                throw new LogicException('Циклическая ссылка parent_id в дереве категорий: ' . $currentId->value);
            }
            $visited[$currentId->value] = true;

            if ($currentId->equals($ancestorId)) {
                return true;
            }

            $currentCategory = $this->catalogRepository->findCategoryById($currentId);
            $currentId = $currentCategory?->parentId;
        }

        return false;
    }
}
