<?php

declare(strict_types=1);

/**
 * Конфигурация веб-приложения Yii2.
 *
 * Секрет ключа куки читается из окружения, а не хранится в коде.
 * Если ключ не задан, приложение падает на старте с понятной ошибкой,
 * чтобы не работать с небезопасным значением по умолчанию.
 *
 * Ответ по умолчанию JSON, тело запроса разбирается штатным JsonParser,
 * версия API выделена в модуль v1, ошибки уходят в ApiErrorHandler.
 */

use Dancecolor\Cart\Http\Bootstrap\DomainBootstrap;
use Dancecolor\Cart\Http\Error\ApiErrorHandler;
use Dancecolor\Cart\Http\Module\V1Module;
use yii\web\JsonParser;
use yii\web\Response;

$cookieKey = getenv('COOKIE_VALIDATION_KEY');
if ($cookieKey === false || $cookieKey === '') {
    throw new RuntimeException('COOKIE_VALIDATION_KEY не задан. Выполни make env или заполни .env вручную.');
}

return [
    'id' => 'dancecolor-cart',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log', DomainBootstrap::class],
    'components' => [
        'request' => [
            'cookieValidationKey' => $cookieKey,
            'parsers' => [
                'application/json' => JsonParser::class,
            ],
        ],
        'response' => [
            'format' => Response::FORMAT_JSON,
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                'GET api/v1/health' => 'v1/health/index',
                'POST api/v1/cart/calculation' => 'v1/cart/calculate',
            ],
        ],
        'errorHandler' => [
            'class' => ApiErrorHandler::class,
        ],
        'log' => [
            'targets' => [
                [
                    'class' => yii\log\FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
    ],
    'modules' => [
        'v1' => [
            'class' => V1Module::class,
        ],
    ],
    'params' => [],
];
