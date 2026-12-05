<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\PromoCode;

use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Промокод как Value Object.
 *
 * Код, процент, диапазон действия и опциональная минимальная сумма.
 * minTotal — семантический null: не у всех промокодов есть порог,
 * фиктивный ноль был бы искажением данных.
 *
 * Границы срока включительны с обеих сторон: с 00:00:00 даты начала
 * до 23:59:59 даты окончания, в поясе магазина. Парсинг строк в даты
 * делает репозиторий: часовой пояс — настройка, а не инвариант домена.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class PromoCode
{
    /**
     * @var string код промокода, например WINTER10
     */
    public string $code;

    /**
     * @var Percent процент скидки
     */
    public Percent $percent;

    /**
     * @var DateTimeImmutable начало действия включительно
     */
    public DateTimeImmutable $dateFrom;

    /**
     * @var DateTimeImmutable конец действия включительно
     */
    public DateTimeImmutable $dateTo;

    /**
     * @var ?Money минимальная сумма корзины, null если порога нет
     */
    public ?Money $minTotal;

    /**
     * Собирает промокод из проверенных значений.
     *
     * @param string $code код промокода
     * @param Percent $percent процент скидки
     * @param DateTimeImmutable $dateFrom начало действия включительно
     * @param DateTimeImmutable $dateTo конец действия включительно
     * @param ?Money $minTotal минимальная сумма, null если порога нет
     */
    public function __construct(
        string $code,
        Percent $percent,
        DateTimeImmutable $dateFrom,
        DateTimeImmutable $dateTo,
        ?Money $minTotal
    ) {
        $trimmedCode = trim($code);
        if ($trimmedCode === '') {
            throw new InvalidArgumentException('Код промокода не может быть пустым.');
        }

        $this->code = $trimmedCode;
        $this->percent = $percent;
        $this->dateFrom = $dateFrom;
        $this->dateTo = $dateTo;
        $this->minTotal = $minTotal;
    }

    /**
     * Проверяет, активен ли промокод в заданный момент.
     *
     * @param DateTimeImmutable $now момент проверки
     *
     * @return bool true, если момент лежит в диапазоне включительно
     */
    public function isActiveAt(DateTimeImmutable $now): bool
    {
        return $now >= $this->dateFrom && $now <= $this->dateTo;
    }
}
