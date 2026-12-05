<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Exception;

use RuntimeException;

/**
 * Базовое исключение доменного правила.
 *
 * Несёт машиночитаемый код ошибки, но не знает, каким HTTP-статусом
 * он будет отправлен клиенту. Соответствие статусам живёт в HTTP-слое.
 *
 * Наследники описывают нарушения бизнес-правил: просроченный промокод,
 * неизвестный товар, недобранная минимальная сумма. Нарушения инвариантов
 * сюда не относятся, для них используется LogicException и статус 500.
 */
class DomainException extends RuntimeException
{
    /**
     * Код ошибки для ответа API.
     *
     * Наследники переопределяют метод и возвращают свой код,
     * например promo_code_expired или catalog_item_not_found.
     *
     * @return string машиночитаемый код ошибки
     */
    public function errorCode(): string
    {
        return 'domain_error';
    }
}
