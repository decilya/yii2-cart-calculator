<?php

declare(strict_types=1);

/**
 * Загрузчик для юнит-тестов.
 *
 * Подключает автозагрузку composer и Yii, задаёт тестовое окружение.
 * Веб-конфигурация здесь не поднимается: юнит-тесты домена не должны
 * зависеть от приложения, контейнера и переменных окружения.
 */

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'test');
