<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Cart;

use Dancecolor\Cart\Domain\Catalog\Sku;

/**
 * Строка входной корзины: артикул и количество.
 *
 * Количество — целое положительное число, гарантируется формой запроса
 * на границе HTTP; домен повторной проверки не делает. Деньги здесь
 * не хранятся: цена приходит из каталога по артикулу.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class CartLine
{
    /**
     * @var Sku артикул товара
     */
    public Sku $sku;

    /**
     * @var int количество единиц товара
     */
    public int $quantity;

    /**
     * Собирает строку корзины.
     *
     * @param Sku $sku артикул товара
     * @param int $quantity количество единиц
     */
    public function __construct(Sku $sku, int $quantity)
    {
        $this->sku = $sku;
        $this->quantity = $quantity;
    }
}
