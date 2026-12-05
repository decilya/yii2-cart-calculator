<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Catalog;

use Dancecolor\Cart\Domain\Money\Money;

/**
 * Товар каталога как Value Object.
 *
 * Хранит данные для расчёта корзины: артикул, название, цену,
 * юрлицо-продавца и набор категорий. Категории участвуют в выборе
 * применимой акции, юрлицо — в разбивке оплаты на два платежа.
 *
 * isGift отличает подарочный товар: подарок добавляется строкой
 * с нулевой ценой и не участвует в порогах скидок и доставки.
 *
 * Инварианты полей проверяются на границе загрузки каталога,
 * здесь повторных проверок нет: объект собирает уже проверенные значения.
 *
 * Свойства объявлены сверху и присваиваются в теле конструктора,
 * property promotion не используется по конвенции проекта.
 */
final readonly class CatalogItem
{
    /**
     * @var Sku артикул товара
     */
    public Sku $sku;

    /**
     * @var string название для отображения
     */
    public string $title;

    /**
     * @var Money цена в рублях
     */
    public Money $price;

    /**
     * @var LegalEntityId юрлицо-продавец
     */
    public LegalEntityId $legalEntityId;

    /**
     * @var CategoryId[] категории, в которые входит товар
     */
    public array $categoryIds;

    /**
     * @var bool признак подарочного товара
     */
    public bool $isGift;

    /**
     * Собирает товар из проверенных значений.
     *
     * @param Sku $sku артикул товара
     * @param string $title название для отображения
     * @param Money $price цена в рублях
     * @param LegalEntityId $legalEntityId юрлицо-продавец
     * @param CategoryId[] $categoryIds категории товара
     * @param bool $isGift признак подарочного товара
     */
    public function __construct(
        Sku $sku,
        string $title,
        Money $price,
        LegalEntityId $legalEntityId,
        array $categoryIds,
        bool $isGift = false
    ) {
        $this->sku = $sku;
        $this->title = $title;
        $this->price = $price;
        $this->legalEntityId = $legalEntityId;
        $this->categoryIds = $categoryIds;
        $this->isGift = $isGift;
    }
}
