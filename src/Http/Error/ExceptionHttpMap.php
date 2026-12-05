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
 * решается, каким статусом и кодом ответит клиент. Новая доменная ошибка
 * добавляет сюда строку, контроллеры и обработчик не меняются.
 *
 * Кроме доменных правил сюда попадают HTTP-исключения Yii: неверный метод,
 * неизвестный маршрут, битый запрос. Они тоже должны отдаваться в едином
 * виде, иначе клиент получит два разных формата ошибки.
 *
 * Нарушение инварианта (LogicException) сюда не попадает: это баг расчёта,
 * его отдаёт стандартный обработчик Yii со статусом 500.
 */
final class ExceptionHttpMap
{
    /**
     * Нужно ли отдавать исключение в едином формате API.
     *
     * @param Throwable $exception пойманное исключение
     *
     * @return bool true для доменных правил и HTTP-исключений Yii
     */
    public function isApiError(Throwable $exception): bool
    {
        return $exception instanceof DomainException || $exception instanceof HttpException;
    }

    /**
     * HTTP-статус для исключения.
     *
     * Доменное правило отдаём как 422, HTTP-исключение берёт свой статус,
     * всё остальное считаем внутренней ошибкой.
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
     * @return string код ошибки, например promo_code_expired или method_not_allowed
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
