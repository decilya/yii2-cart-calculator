<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Contract;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;
use Dancecolor\Cart\Domain\Money\Percent;

/**
 * Политика скидок по категориям.
 *
 * Определяет, какая скидка применяется к товару из набора акций
 * категорий. Правило выбора зафиксировано в README: между категорийными
 * акциями берётся максимум, а не сумма; наследование строго вниз;
 * скрытая категория выключает только свою акцию.
 *
 * Акции передаются параметром, а не тянутся внутри: это держит сервис
 * stateless и позволяет тестировать политику без репозитория данных.
 */
interface DiscountResolver
{
    /**
     * Возвращает применимую скидку для товара или null, если акций нет.
     *
     * @param CatalogItem $catalogItem товар, для которого ищем скидку
     * @param CategoryPromotion[] $promotions набор акций категорий
     *
     * @return ?Percent максимальная применимая скидка или null, если ни одна акция не подходит
     */
    public function resolveForItem(CatalogItem $catalogItem, array $promotions): ?Percent;
}
