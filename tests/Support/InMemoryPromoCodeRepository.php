<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Support;

use Dancecolor\Cart\Domain\Contract\PromoCodeRepository;
use Dancecolor\Cart\Domain\PromoCode\PromoCode;

/**
 * Дубль репозитория промокодов для доменных тестов калькулятора.
 *
 * Хранит переданные промокоды в памяти. Нужен, чтобы калькулятор
 * тестировался без JSON и файловой системы: домен не должен зависеть
 * от инфраструктуры даже в тестах.
 */
final class InMemoryPromoCodeRepository implements PromoCodeRepository
{
    /**
     * @var array<string, PromoCode> промокоды, индексированные по коду
     */
    private array $promoCodes;

    /**
     * Запоминает промокоды для ответов findByCode.
     *
     * @param PromoCode[] $promoCodes список промокодов
     */
    public function __construct(array $promoCodes)
    {
        $this->promoCodes = [];
        foreach ($promoCodes as $promoCode) {
            $this->promoCodes[$promoCode->code] = $promoCode;
        }
    }

    /**
     * Ищет промокод по коду среди переданных.
     *
     * @param string $code код промокода
     *
     * @return ?PromoCode промокод или null, если не найден
     */
    public function findByCode(string $code): ?PromoCode
    {
        return $this->promoCodes[$code] ?? null;
    }
}
