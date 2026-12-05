<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Cart;

use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;

/**
 * Посчитанная строка корзины для ответа API.
 *
 * base — цена, умноженная на количество, без скидки; discount — точная
 * доля скидки до округления; total — итог строки, округлённый один раз
 * до рубля. Из-за округления base минус discount может отличаться от
 * total на копейки: это осознанно, итог строки считается один раз
 * и не пересчитывается.
 *
 * isGift отмечает подарочную строку: цена и итог нулевые, в порогах
 * и скидках она не участвует.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class CartLineResult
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
     * @var Money цена единицы товара
     */
    public Money $unitPrice;

    /**
     * @var int количество единиц
     */
    public int $quantity;

    /**
     * @var Money сумма строки без скидки
     */
    public Money $base;

    /**
     * @var Percent применённый процент скидки
     */
    public Percent $discountPercent;

    /**
     * @var Money точная сумма скидки до округления
     */
    public Money $discount;

    /**
     * @var Money итог строки после округления до рубля
     */
    public Money $total;

    /**
     * @var bool признак подарочной строки
     */
    public bool $isGift;

    /**
     * Собирает посчитанную строку.
     *
     * @param Sku $sku артикул товара
     * @param string $title название для отображения
     * @param Money $unitPrice цена единицы
     * @param int $quantity количество единиц
     * @param Money $base сумма без скидки
     * @param Percent $discountPercent применённый процент
     * @param Money $discount точная сумма скидки
     * @param Money $total итог после округления
     * @param bool $isGift признак подарочной строки
     */
    public function __construct(
        Sku $sku,
        string $title,
        Money $unitPrice,
        int $quantity,
        Money $base,
        Percent $discountPercent,
        Money $discount,
        Money $total,
        bool $isGift
    ) {
        $this->sku = $sku;
        $this->title = $title;
        $this->unitPrice = $unitPrice;
        $this->quantity = $quantity;
        $this->base = $base;
        $this->discountPercent = $discountPercent;
        $this->discount = $discount;
        $this->total = $total;
        $this->isGift = $isGift;
    }
}
