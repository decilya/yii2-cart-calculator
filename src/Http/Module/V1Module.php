<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Module;

use yii\base\Module;

/**
 * Первая версия HTTP API.
 *
 * Версионирование сделано модулем, а не префиксом в контроллере:
 * когда появится v2, она получит свой модуль и свои контроллеры,
 * а v1 останется нетронутой для старых клиентов.
 */
final class V1Module extends Module
{
    /**
     * Задаёт пространство имён контроллеров версии.
     *
     * Без этого Yii искал бы контроллеры в пространстве модуля по умолчанию
     * и не нашёл бы HealthController, поэтому каталог указан явно.
     *
     * @return void
     */
    public function init(): void
    {
        parent::init();
        $this->controllerNamespace = 'Dancecolor\\Cart\\Http\\Controller\\V1';
    }
}
