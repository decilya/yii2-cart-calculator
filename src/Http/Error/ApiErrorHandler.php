<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Error;

use Throwable;
use Yii;
use yii\web\Application as WebApplication;
use yii\web\ErrorHandler;
use yii\web\Response as WebResponse;

/**
 * Отдаёт ошибки API единым JSON-ответом.
 *
 * Обработчик только формирует ответ, решение о статусе и коде принимает
 * отдельный класс ExceptionHttpMap. Он внедряется через конструктор.
 * Всё, что не является доменным правилом или HTTP-ошибкой, уходит
 * в стандартный обработчик Yii, чтобы не скрывать баги расчёта.
 */
final class ApiErrorHandler extends ErrorHandler
{
    /**
     * @var ExceptionHttpMap таблица соответствия исключений ответам
     */
    private ExceptionHttpMap $exceptionMap;

    /**
     * Собирает обработчик с таблицей ошибок.
     *
     * Yii создаёт компонент через контейнер, поэтому типизированная
     * зависимость подставляется сама, а конфигурация уходит родителю.
     *
     * @param ExceptionHttpMap $exceptionMap таблица соответствия исключений ответам
     * @param array<string, mixed> $config конфигурация компонента Yii
     */
    public function __construct(ExceptionHttpMap $exceptionMap, array $config = [])
    {
        $this->exceptionMap = $exceptionMap;
        parent::__construct($config);
    }

    /**
     * Формирует ответ на пойманное исключение.
     *
     * Единый JSON отдаём только в веб-приложении: в консоли компонент
     * response другой, и формат ответа там не имеет смысла. Проверка
     * типа приложения заодно сужает тип для статического анализа:
     * в описаниях Yii Yii::$app может отсутствовать.
     *
     * @param Throwable $exception пойманное исключение
     *
     * @return void
     */
    protected function renderException($exception): void
    {
        $app = Yii::$app;

        if ($this->exceptionMap->isApiError($exception) && $app instanceof WebApplication) {
            $response = $app->getResponse();
            $response->format = WebResponse::FORMAT_JSON;
            $response->setStatusCode($this->exceptionMap->statusCode($exception));
            $response->data = [
                'error' => [
                    'code' => $this->exceptionMap->errorCode($exception),
                    'message' => $exception->getMessage(),
                ],
            ];
            $response->send();

            return;
        }

        parent::renderException($exception);
    }
}
