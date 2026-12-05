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
 * Границы включительны с обеих сторон, как у промокода. Парсинг дат
 * делает репозиторий каталога: пояс — настройка, не инвариант домена.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class CategoryPromotion
{
    /**
     * @var CategoryId категория, к которой привязана акция
     */
    public CategoryId $categoryId;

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
     * Собирает акцию из проверенных значений.
     *
     * @param CategoryId $categoryId категория акции
     * @param Percent $percent процент скидки
     * @param DateTimeImmutable $dateFrom начало действия включительно
     * @param DateTimeImmutable $dateTo конец действия включительно
     */
    public function __construct(
        CategoryId $categoryId,
        Percent $percent,
        DateTimeImmutable $dateFrom,
        DateTimeImmutable $dateTo
    ) {
        $this->categoryId = $categoryId;
        $this->percent = $percent;
        $this->dateFrom = $dateFrom;
        $this->dateTo = $dateTo;
    }

    /**
     * Проверяет, активна ли акция в заданный момент.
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
