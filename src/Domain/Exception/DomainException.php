<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Exception;

use RuntimeException;

/**
 * Исключение доменного правила с машиночитаемым кодом.
 *
 * Код приходит в конструкторе и открыт как public readonly: геттер-прокладка
 * не нужен, HTTP-слой читает поле напрямую. Домен не знает, каким статусом
 * код будет отправлен клиенту: соответствие живёт в ExceptionHttpMap.
 *
 * Отдельные классы-наследники под каждый код не заводим: коды живут
 * в константах этого класса, бросается сам DomainException. Это избавляет
 * от четырёх одинаковых классов ради одной строки.
 *
 * Нарушения инвариантов сюда не относятся: для них LogicException и 500.
 */
final class DomainException extends RuntimeException
{
    /**
     * Товар не найден в каталоге по артикулу.
     */
    public const CATALOG_ITEM_NOT_FOUND = 'catalog_item_not_found';

    /**
     * Промокод с таким кодом не существует.
     */
    public const PROMO_CODE_NOT_FOUND = 'promo_code_not_found';

    /**
     * Промокод неактивен на момент расчёта.
     */
    public const PROMO_CODE_EXPIRED = 'promo_code_expired';

    /**
     * Итог корзины ниже минимальной суммы промокода.
     */
    public const PROMO_CODE_MIN_TOTAL_NOT_REACHED = 'promo_code_min_total_not_reached';

    /**
     * @var string код ошибки для ответа API
     */
    public readonly string $errorCode;

    /**
     * Собирает ошибку правила с кодом.
     *
     * @param string $message описание нарушения
     * @param string $errorCode код ошибки
     */
    public function __construct(string $message, string $errorCode)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
    }
}
