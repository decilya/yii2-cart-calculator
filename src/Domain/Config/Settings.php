<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Config;

/**
 * Пороги и проценты магазина как неизменяемый Value Object.
 *
 * Все поля открыты как public readonly: это готовые к чтению значения,
 * геттеры-прокладки для них не нужны. Источник данных один, поэтому
 * интерфейс с реализациями здесь был бы лишней прослойкой; подмена
 * источника делается заменой загрузчика в месте сборки зависимостей.
 *
 * Все значения - строки. Чисел и тем более float здесь нет, чтобы
 * деньги и проценты шли через bcmath без приведений.
 */
final readonly class Settings
{
    /**
     * @var string процент скидки зарегистрированного покупателя
     */
    public string $registeredDiscountPercent;

    /**
     * @var string порог выдачи подарка в рублях
     */
    public string $giftThreshold;

    /**
     * @var string порог бесплатной стандартной доставки в рублях
     */
    public string $freeDeliveryThreshold;

    /**
     * @var string артикул подарочного товара
     */
    public string $giftSku;

    /**
     * @var string идентификатор часового пояса магазина
     */
    public string $timezone;

    /**
     * @var string цена стандартной доставки в рублях
     */
    public string $standardDeliveryPrice;

    /**
     * @var string цена экспресс-доставки в рублях
     */
    public string $expressDeliveryPrice;

    /**
     * Собирает настройки из проверенных строковых значений.
     *
     * Присвоение явное, без promotion, чтобы каждое поле было видно
     * в теле класса. Валидация источника выполняется в загрузчике.
     *
     * @param string $registeredDiscountPercent процент скидки зарегистрированного покупателя
     * @param string $giftThreshold порог выдачи подарка в рублях
     * @param string $freeDeliveryThreshold порог бесплатной доставки в рублях
     * @param string $giftSku артикул подарочного товара
     * @param string $timezone идентификатор часового пояса
     * @param string $standardDeliveryPrice цена стандартной доставки в рублях
     * @param string $expressDeliveryPrice цена экспресс-доставки в рублях
     */
    public function __construct(
        string $registeredDiscountPercent,
        string $giftThreshold,
        string $freeDeliveryThreshold,
        string $giftSku,
        string $timezone,
        string $standardDeliveryPrice,
        string $expressDeliveryPrice
    ) {
        $this->registeredDiscountPercent = $registeredDiscountPercent;
        $this->giftThreshold = $giftThreshold;
        $this->freeDeliveryThreshold = $freeDeliveryThreshold;
        $this->giftSku = $giftSku;
        $this->timezone = $timezone;
        $this->standardDeliveryPrice = $standardDeliveryPrice;
        $this->expressDeliveryPrice = $expressDeliveryPrice;
    }
}
