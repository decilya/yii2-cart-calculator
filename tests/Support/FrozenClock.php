<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * Замороженные часы для интеграционных тестов.
 *
 * Отдаёт один и тот же момент вместо системного времени, чтобы тесты
 * над фикстурами с датами не зависели от дня запуска и не ломались
 * после окончания периода действия акций и промокодов.
 */
final class FrozenClock implements ClockInterface
{
    /**
     * @var DateTimeImmutable застывший момент в поясе магазина
     */
    private DateTimeImmutable $moment;

    /**
     * Запоминает момент в заданном поясе.
     *
     * @param string $moment момент в формате Y-m-d H:i:s
     * @param string $timezone идентификатор пояса магазина
     */
    public function __construct(string $moment, string $timezone)
    {
        $this->moment = new DateTimeImmutable($moment, new DateTimeZone($timezone));
    }

    /**
     * Возвращает застывший момент вместо системного времени.
     *
     * @return DateTimeImmutable фиксированный момент
     */
    public function now(): DateTimeImmutable
    {
        return $this->moment;
    }
}
