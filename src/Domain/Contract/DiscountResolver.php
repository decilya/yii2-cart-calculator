<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Contract;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Discount\CategoryPromotion;
use Dancecolor\Cart\Domain\Money\Percent;
use DateTimeImmutable;

/**
 * Политика скидок по категориям.
 *
 * Определяет, какая скидка применяется к товару из набора акций
 * категорий. Правило выбора зафиксировано в README: между категорийными
 * акциями берётся максимум, а не сумма; наследование строго вниз;
 * скрытая категория выключает только свою акцию.
 *
 * Момент проверки передаётся параметром, а не берётся из часов внутри:
 * это гарантирует детерминированность расчёта одной корзины даже на
 * границе суток акции.
 */
interface DiscountResolver
{
    /**
     * Возвращает применимую скидку для товара или null, если акций нет.
     *
     * @param CatalogItem $catalogItem товар, для которого ищем скидку
     * @param CategoryPromotion[] $promotions набор акций категорий
     * @param DateTimeImmutable $now момент проверки (один на весь расчёт корзины)
     *
     * @return ?Percent максимальная применимая скидка или null
     */
    public function resolveForItem(CatalogItem $catalogItem, array $promotions, DateTimeImmutable $now): ?Percent;
}
