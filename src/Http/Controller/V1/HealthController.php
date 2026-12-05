<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Controller\V1;

use Psr\Clock\ClockInterface;
use yii\filters\ContentNegotiator;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\Response;

/**
 * Служебная проверка живости сервиса.
 *
 * Маршрут нужен для smoke-теста после запуска и для проверки Docker.
 * Заодно он показывает, что контейнер Yii внедряет зависимости
 * прямо в конструктор контроллера.
 */
final class HealthController extends Controller
{
    /**
     * @var ClockInterface часы магазина, внедряются контейнером
     */
    private ClockInterface $clock;

    /**
     * Собирает контроллер с внедрёнными часами.
     *
     * Yii создаёт контроллер через Yii::createObject, передавая $id и $module
     * позиционно. Типизированную зависимость контейнер дотягивает сам
     * по имени типа. Присвоение явное, без promotion, чтобы поле было
     * видно в теле класса.
     *
     * @param string $id идентификатор контроллера
     * @param \yii\base\Module $module модуль, которому принадлежит контроллер
     * @param ClockInterface $clock часы магазина
     * @param array<string, mixed> $config конфигурация Yii
     */
    public function __construct($id, $module, ClockInterface $clock, array $config = [])
    {
        $this->clock = $clock;
        parent::__construct($id, $module, $config);
    }

    /**
     * Ограничивает маршрут методом GET и фиксирует формат JSON.
     *
     * VerbFilter вернёт 405 на любой другой метод, этот ответ приведёт
     * к единому виду ApiErrorHandler. ContentNegotiator гарантирует JSON
     * даже при нестандартном заголовке Accept.
     *
     * @return array<string, array<string, mixed>> конфигурация поведений
     */
    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'index' => ['GET'],
                ],
            ],
            'content' => [
                'class' => ContentNegotiator::class,
                'formats' => [
                    'application/json' => Response::FORMAT_JSON,
                ],
            ],
        ];
    }

    /**
     * Возвращает статус и текущее время в поясе магазина.
     *
     * @return array{status: string, moscow_time: string} признак живости и метка времени
     */
    public function actionIndex(): array
    {
        return [
            'status' => 'ok',
            'moscow_time' => $this->clock->now()->format(DATE_ATOM),
        ];
    }
}
