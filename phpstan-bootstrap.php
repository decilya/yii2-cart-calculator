<?php

declare(strict_types=1);

/**
 * Bootstrap для PHPStan: подключает Yii, чтобы статический анализ
 * знал про классы фреймворка и не ругался на Yii::$app и Yii::$container.
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');
