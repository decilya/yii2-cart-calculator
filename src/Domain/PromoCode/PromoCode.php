<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\PromoCode;

use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use DateTimeImmutable;

/**
 * Промокод как Value Object.
 *
 * Хранит код, процент скидки, диапазон действия и опциональную
 * минимальную сумму. Минимальная сумма — ?Money: не у всех промокодов
 * есть порог, и подставлять фиктивный ноль было бы искажением данных.
 *
 * Границы срока включительны с обеих сторон: промокод действует
 * с 00:00:00 даты начала до 23:59:59 даты окончания. Это зафиксировано
 * в таблице решений README ("Europe/Moscow, границы суток включительно").
 *
 * Парсинг строк в даты делает инфраструктурный слой (репозиторий),
 * потому что часовой пояс — настройка, а не инвариант домена.
 *
 * Все поля открыты как public readonly, геттеры-прокладки не заведены.
 */
final readonly class PromoCode
{

    /**
     * @param string $code код промокода, например WINTER10
     * @param Percent $percent процент скидки
     * @param DateTimeImmutable $dateFrom начало действия включительно
     * @param DateTimeImmutable $dateTo конец действия включительно
     * @param ?Money $minTotal минимальная сумма корзины, null если порога нет
     */
    public function __construct(
        public string $code,
        public Percent $percent,
        public DateTimeImmutable $dateFrom,
        public DateTimeImmutable $dateTo,
        public ?Money $minTotal
    ) {
    }

    /**
     * Проверяет, активен ли промокод в заданный момент.
     *
     * Сравнивает текущее время с диапазоном [dateFrom, dateTo].
     * Границы включительны: если сейчас ровно dateFrom или dateTo —
     * промокод считается активным.
     *
     * @param DateTimeImmutable $now момент проверки
     *
     * @return bool true, если промокод активен в заданный момент
     */
    public function isActiveAt(DateTimeImmutable $now): bool
    {
        return $now >= $this->dateFrom && $now <= $this->dateTo;
    }
}
