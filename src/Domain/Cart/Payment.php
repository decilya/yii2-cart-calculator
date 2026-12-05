<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Cart;

use Dancecolor\Cart\Domain\Catalog\LegalEntityId;
use Dancecolor\Cart\Domain\Money\Money;

/**
 * Платёж одного юрлица в разбивке заказа.
 *
 * Товары продают два юрлица, поэтому оплата делится на два платежа.
 * Доставка целиком относится на юрлицо с большей суммой товаров;
 * при равенстве — на юрлицо с лексикографически меньшим идентификатором.
 * Сумма двух платежей всегда равна итогу заказа.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class Payment
{
    /**
     * @var LegalEntityId юрлицо-получатель платежа
     */
    public LegalEntityId $legalEntityId;

    /**
     * @var Money сумма платежа
     */
    public Money $amount;

    /**
     * Собирает платёж юрлица.
     *
     * @param LegalEntityId $legalEntityId юрлицо-получатель
     * @param Money $amount сумма платежа
     */
    public function __construct(LegalEntityId $legalEntityId, Money $amount)
    {
        $this->legalEntityId = $legalEntityId;
        $this->amount = $amount;
    }
}
