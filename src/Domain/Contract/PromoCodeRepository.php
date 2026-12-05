<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Contract;

use Dancecolor\Cart\Domain\PromoCode\PromoCode;

/**
 * Репозиторий промокодов.
 *
 * Интерфейс для доступа к данным промокодов. Доменный слой не знает,
 * откуда берутся промокоды - из JSON, MySQL или внешнего API.
 * Конкретная реализация живёт в инфраструктуре.
 */
interface PromoCodeRepository
{
    /**
     * Ищет промокод по коду.
     *
     * Возвращает null, если промокод с таким кодом не найден.
     * Это нормальная ситуация - клиент мог ввести несуществующий код,
     * и ошибка бросается только при попытке применить его к корзине.
     *
     * @param string $code код промокода
     *
     * @return ?PromoCode промокод или null, если не найден
     */
    public function findByCode(string $code): ?PromoCode;
}
