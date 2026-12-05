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
 * Примеры кодов: catalog_item_not_found, promo_code_not_found,
 * promo_code_expired, promo_code_min_total_not_reached.
 * Нарушения инвариантов сюда не относятся: для них LogicException и 500.
 */
final class DomainException extends RuntimeException
{
    /**
     * @var string код ошибки для ответа API
     */
    public readonly string $errorCode;

    /**
     * Собирает ошибку правила с кодом.
     *
     * @param string $message  описание нарушения
     * @param string $errorCode  код ошибки
     */
    public function __construct(string $message, string $errorCode)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
    }
}
