<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Cart;

/**
 * Входная команда расчёта корзины.
 *
 * Неизменяемый объект с открытыми полями: собирается формой запроса
 * после validate(), домен получает уже проверенные значения.
 *
 * promoCode — семантический null: покупатель может не вводить промокод.
 * registered — явный булев флаг вместо null-статуса.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class CalculateCartCommand
{
    /**
     * @var CartLine[] строки корзины
     */
    public array $lines;

    /**
     * @var bool признак зарегистрированного покупателя
     */
    public bool $registered;

    /**
     * @var ?string код промокода, null если промокод не введён
     */
    public ?string $promoCode;

    /**
     * @var DeliveryType тип доставки
     */
    public DeliveryType $deliveryType;

    /**
     * Собирает команду расчёта.
     *
     * @param CartLine[] $lines строки корзины
     * @param bool $registered признак зарегистрированного покупателя
     * @param ?string $promoCode код промокода или null
     * @param DeliveryType $deliveryType тип доставки
     */
    public function __construct(array $lines, bool $registered, ?string $promoCode, DeliveryType $deliveryType)
    {
        $this->lines = $lines;
        $this->registered = $registered;
        $this->promoCode = $promoCode;
        $this->deliveryType = $deliveryType;
    }
}
