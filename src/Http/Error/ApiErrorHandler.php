<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Error;

use Throwable;
use Yii;
use yii\web\Application as WebApplication;
use yii\web\ErrorHandler;
use yii\web\Response as WebResponse;

/**
 * Отдаёт ошибки API единым JSON-конвертом, включая 500.
 *
 * Статус и код решает ExceptionHttpMap, обработчик только рисует ответ.
 * Внутренние ошибки (LogicException, ValueError и прочие) тоже уходят
 * в JSON: клиент API не должен разбирать HTML-страницу ошибки.
 * В прод детали внутренней ошибки скрываются, наружу идёт общее
 * сообщение; логирует исключение родительский handleException, здесь
 * только отрисовка.
 *
 * В консольном приложении веб-ответа нет, обработка уходит родителю.
 *
 * CSRF отключён у API-контроллера: эндпоинт не использует куки
 * аутентификации, токен не нужен.
 */
final class ApiErrorHandler extends ErrorHandler
{
    /**
     * @var ExceptionHttpMap таблица соответствия исключений ответам
     */
    private ExceptionHttpMap $exceptionMap;

    /**
     * Собирает обработчик с внедрённой таблицей ошибок.
     *
     * @param ExceptionHttpMap $exceptionMap таблица соответствий
     * @param array<string, mixed> $config конфигурация компонента Yii
     */
    public function __construct(ExceptionHttpMap $exceptionMap, array $config = [])
    {
        $this->exceptionMap = $exceptionMap;
        parent::__construct($config);
    }

    /**
     * Отрисовывает исключение единым JSON-ответом.
     *
     * Параметр без типа в сигнатуре — совместимость с родителем Yii2,
     * фактический тип гарантирует вызов из handleException.
     *
     * @param Throwable $exception пойманное исключение
     *
     * @return void
     */
    protected function renderException($exception): void
    {
        // Граница фреймворка: приложение берём у Yii. Проверка типа
        // веб-приложения отсекает консоль и сужает тип для статического
        // анализа: Yii::$app описан как union с null.
        $app = Yii::$app;

        if (!$app instanceof WebApplication) {
            parent::renderException($exception);

            return;
        }

        $response = $app->getResponse();
        $statusCode = $this->exceptionMap->statusCode($exception);

        $response->format = WebResponse::FORMAT_JSON;
        $response->setStatusCode($statusCode);
        $response->data = [
            'error' => [
                'code' => $this->exceptionMap->errorCode($exception),
                'message' => $this->messageFor($exception, $statusCode),
            ],
        ];
        $response->send();
    }

    /**
     * Текст ошибки для клиента.
     *
     * Внутренняя ошибка отдаётся общим сообщением без деталей:
     * детали уже записаны в лог родительским handleException.
     * Доменные и HTTP-ошибки несут безопасный текст правила.
     *
     * @param Throwable $exception пойманное исключение
     * @param int $statusCode статус ответа
     *
     * @return string сообщение для тела ответа
     */
    private function messageFor(Throwable $exception, int $statusCode): string
    {
        if ($statusCode === 500) {
            return 'Внутренняя ошибка сервера.';
        }

        return $exception->getMessage();
    }
}
