<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Error;

use Dancecolor\Cart\Domain\Exception\DomainException;
use Throwable;
use yii\web\HttpException;

/**
 * Таблица соответствия исключений HTTP-ответам.
 *
 * Доменные исключения не знают про HTTP. Здесь, на границе фреймворка,
 * решается статус и код ответа. Новая доменная ошибка добавляет строку,
 * контроллеры и обработчик не меняются.
 *
 * Статус и код разведены по двум методам осознанно: общий DTO ради
 * двух полей запрещён конвенцией проекта, а дублирование instanceof
 * здесь дешевле лишней сущности.
 *
 * Нарушение инварианта (LogicException) — это баг расчёта: статус 500
 * и код internal_error, детали скрывает обработчик в prod.
 */
final class ExceptionHttpMap
{
    /**
     * HTTP-статус для исключения.
     *
     * @param Throwable $exception пойманное исключение
     *
     * @return int HTTP-статус ответа
     */
    public function statusCode(Throwable $exception): int
    {
        if ($exception instanceof DomainException) {
            return 422;
        }

        if ($exception instanceof HttpException) {
            return $exception->statusCode;
        }

        return 500;
    }

    /**
     * Машиночитаемый код ошибки для тела ответа.
     *
     * @param Throwable $exception пойманное исключение
     *
     * @return string код ошибки, например promo_code_expired
     */
    public function errorCode(Throwable $exception): string
    {
        if ($exception instanceof DomainException) {
            return $exception->errorCode();
        }

        if ($exception instanceof HttpException) {
            return match ($exception->statusCode) {
                400 => 'bad_request',
                404 => 'not_found',
                405 => 'method_not_allowed',
                422 => 'unprocessable_entity',
                default => 'http_error',
            };
        }

        return 'internal_error';
    }
}
