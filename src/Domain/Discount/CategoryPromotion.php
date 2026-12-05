<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Discount;

use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Money\Percent;
use DateTimeImmutable;

/**
 * Акция категории как Value Object.
 *
 * Привязывает процент скидки к категории и диапазону действия.
 * Границы срока включительны с обеих сторон, как у промокода: акция
 * действует с 00:00:00 даты начала до 23:59:59 даты окончания.
 *
 * Парсинг строк в даты делает инфраструктурный слой (репозиторий
 * каталога), потому что часовой пояс - настройка, а не инвариант домена.
 *
 * Все поля открыты как public readonly, геттеры-прокладки не заведены.
 */
final readonly class CategoryPromotion
{
    /**
     * @param CategoryId $categoryId категория, к которой привязана акция
     * @param Percent $percent процент скидки
     * @param DateTimeImmutable $dateFrom начало действия включительно
     * @param DateTimeImmutable $dateTo конец действия включительно
     */
    public function __construct(
        public CategoryId $categoryId,
        public Percent $percent,
        public DateTimeImmutable $dateFrom,
        public DateTimeImmutable $dateTo
    ) {
    }

    /**
     * Проверяет, активна ли акция в заданный момент.
     *
     * @param DateTimeImmutable $now момент проверки
     *
     * @return bool true, если акция активна в заданный момент
     */
    public function isActiveAt(DateTimeImmutable $now): bool
    {
        return $now >= $this->dateFrom && $now <= $this->dateTo;
    }
}
