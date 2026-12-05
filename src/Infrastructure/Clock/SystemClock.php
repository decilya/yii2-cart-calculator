<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Infrastructure\Clock;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * Боевые часы магазина.
 *
 * Часовой пояс приходит из настроек, а не зашит в класс. Все сравнения
 * дат акций и промокодов идут в этом поясе, даже если сервер живёт в UTC.
 * В тестах реализация заменяется замороженными часами, чтобы проверять
 * границы суток детерминированно.
 */
final class SystemClock implements ClockInterface
{
    /**
     * @var DateTimeZone часовой пояс магазина
     */
    private DateTimeZone $timezone;

    /**
     * Создаёт часы с заданным поясом.
     *
     * @param string $timezone идентификатор пояса, например Europe/Moscow
     */
    public function __construct(string $timezone)
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    /**
     * Текущий момент в часовом поясе магазина.
     *
     * @return DateTimeImmutable текущее время в поясе магазина
     */
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', $this->timezone);
    }
}
