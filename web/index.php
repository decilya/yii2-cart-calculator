<?php

declare(strict_types=1);

/**
 * Фронт-контроллер HTTP-приложения.
 *
 * Единственная точка входа веб-запросов. Режим отладки и окружение
 * берутся из переменных окружения, которые docker compose пробрасывает
 * из .env. Если переменные не заданы, включается безопасный режим:
 * отладка выключена, окружение prod. Рабочие значения лежат в .env.
 */

$debug = getenv('APP_DEBUG') === '1';
defined('YII_DEBUG') or define('YII_DEBUG', $debug);

$env = getenv('APP_ENV');
defined('YII_ENV') or define('YII_ENV', is_string($env) && $env !== '' ? $env : 'prod');

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';

$config = require dirname(__DIR__) . '/config/web.php';

(new yii\web\Application($config))->run();
