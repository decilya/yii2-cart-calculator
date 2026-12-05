<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Catalog;

use Dancecolor\Cart\Domain\Money\Money;

/**
 * Товар каталога как Value Object.
 *
 * Хранит данные, необходимые для расчёта корзины: артикул, название,
 * цену, юрлицо-продавца и набор категорий. Категории участвуют в выборе
 * применимой акции, юрлицо - в разбивке оплаты на два платежа.
 *
 * Поле isGift отличает подарочный товар от обычного: подарок добавляется
 * в корзину как строка с нулевой ценой и не участвует в порогах скидок
 * и бесплатной доставки. По умолчанию false, потому что большинство
 * товаров в каталоге - обычные.
 *
 * Все поля открыты как public readonly, геттеры-прокладки не заведены.
 */
final readonly class CatalogItem
{
    /**
     * @param Sku $sku артикул товара
     * @param string $title название для отображения
     * @param Money $price цена в рублях
     * @param LegalEntityId $legalEntityId юрлицо-продавец
     * @param CategoryId[] $categoryIds категории, в которые входит товар
     * @param bool $isGift признак подарочного товара
     */
    public function __construct(
        public Sku $sku,
        public string $title,
        public Money $price,
        public LegalEntityId $legalEntityId,
        public array $categoryIds,
        public bool $isGift = false
    ) {
    }
}
