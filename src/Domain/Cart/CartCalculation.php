<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Cart;

use Dancecolor\Cart\Domain\Money\Money;

/**
 * Результат расчёта корзины для ответа API.
 *
 * goodsTotal — сумма итогов строк после скидок и округления, без доставки
 * и без подарка (подарок нулевой и в порогах не участвует).
 * discountTotal — эффективная скидка: база минус goodsTotal, то есть
 * с учётом округления строк, чтобы суммы в ответе сходились.
 * deliveryPrice — цена доставки, ноль для бесплатной стандартной.
 * giftIncluded — явный булев флаг вместо null-статуса подарка.
 * payments — ровно два платежа, их сумма равна grandTotal.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class CartCalculation
{
    /**
     * @var CartLineResult[] посчитанные строки, включая подарочную если выдан
     */
    public array $lines;

    /**
     * @var Money сумма товаров после скидок и округления
     */
    public Money $goodsTotal;

    /**
     * @var Money эффективная скидка с учётом округления строк
     */
    public Money $discountTotal;

    /**
     * @var Money цена доставки, ноль если бесплатная
     */
    public Money $deliveryPrice;

    /**
     * @var bool признак выданного подарка
     */
    public bool $giftIncluded;

    /**
     * @var bool применился ли промокод хоть к одной строке
     */
    public bool $promoCodeApplied;

    /**
     * @var Money итог заказа: товары плюс доставка
     */
    public Money $grandTotal;

    /**
     * @var Payment[] два платежа по юрлицам
     */
    public array $payments;

    /**
     * Собирает результат расчёта.
     *
     * @param CartLineResult[] $lines посчитанные строки
     * @param Money $goodsTotal сумма товаров после скидок
     * @param Money $discountTotal эффективная скидка
     * @param Money $deliveryPrice цена доставки
     * @param bool $giftIncluded признак подарка
     * @param Money $grandTotal итог заказа
     * @param Payment[] $payments два платежа по юрлицам
     */
    public function __construct(
        array $lines,
        Money $goodsTotal,
        Money $discountTotal,
        Money $deliveryPrice,
        bool $giftIncluded,
        bool $promoCodeApplied,
        Money $grandTotal,
        array $payments
    ) {
        $this->lines = $lines;
        $this->goodsTotal = $goodsTotal;
        $this->discountTotal = $discountTotal;
        $this->deliveryPrice = $deliveryPrice;
        $this->giftIncluded = $giftIncluded;
        $this->promoCodeApplied = $promoCodeApplied;
        $this->grandTotal = $grandTotal;
        $this->payments = $payments;
    }
}
