<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Config;

use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;

/**
 * Пороги и проценты магазина как неизменяемый Value Object.
 *
 * Все денежные поля — Money, процент — Percent, артикул подарка — Sku:
 * инварианты проверяются в момент загрузки настроек, а не при первом
 * расчёте. Строкой остаётся только идентификатор часового пояса:
 * его используют часы и репозитории, а не денежная арифметика.
 *
 * Поля открыты как public readonly: геттеры-прокладки не нужны.
 * Источник данных один, интерфейс с реализациями был бы лишней прослойкой.
 */
final readonly class Settings
{
    /**
     * @var Percent скидка зарегистрированного покупателя
     */
    public readonly Percent $registeredDiscount;

    /**
     * @var Money порог выдачи подарка
     */
    public readonly Money $giftThreshold;

    /**
     * @var Money порог бесплатной стандартной доставки
     */
    public readonly Money $freeDeliveryThreshold;

    /**
     * @var Sku артикул подарочного товара
     */
    public readonly Sku $giftSku;

    /**
     * @var string идентификатор часового пояса магазина
     */
    public readonly string $timezone;

    /**
     * @var Money цена стандартной доставки
     */
    public readonly Money $standardDeliveryPrice;

    /**
     * @var Money цена экспресс-доставки
     */
    public readonly Money $expressDeliveryPrice;

    /**
     * Собирает настройки из проверенных значений.
     *
     * @param Percent $registeredDiscount скидка зарегистрированного
     * @param Money $giftThreshold порог подарка
     * @param Money $freeDeliveryThreshold порог бесплатной доставки
     * @param Sku $giftSku артикул подарка
     * @param string $timezone идентификатор пояса
     * @param Money $standardDeliveryPrice цена стандартной доставки
     * @param Money $expressDeliveryPrice цена экспресс-доставки
     */
    public function __construct(
        Percent $registeredDiscount,
        Money $giftThreshold,
        Money $freeDeliveryThreshold,
        Sku $giftSku,
        string $timezone,
        Money $standardDeliveryPrice,
        Money $expressDeliveryPrice
    ) {
        $this->registeredDiscount = $registeredDiscount;
        $this->giftThreshold = $giftThreshold;
        $this->freeDeliveryThreshold = $freeDeliveryThreshold;
        $this->giftSku = $giftSku;
        $this->timezone = $timezone;
        $this->standardDeliveryPrice = $standardDeliveryPrice;
        $this->expressDeliveryPrice = $expressDeliveryPrice;
    }
}
