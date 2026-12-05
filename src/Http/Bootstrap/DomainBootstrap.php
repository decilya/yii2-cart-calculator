<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Bootstrap;

use Dancecolor\Cart\Domain\Config\Settings;
use Dancecolor\Cart\Infrastructure\Clock\SystemClock;
use Dancecolor\Cart\Infrastructure\Config\JsonSettingsLoader;
use Psr\Clock\ClockInterface;
use Yii;
use yii\base\Application;
use yii\base\BootstrapInterface;
use Dancecolor\Cart\Domain\Contract\PromoCodeRepository;
use Dancecolor\Cart\Infrastructure\PromoCode\JsonPromoCodeRepository;

/**
 * Место сборки зависимостей: единственное место, где интерфейсы
 * связываются с конкретными реализациями.
 *
 * Домен и прикладной слой не знают, откуда берутся настройки и часы.
 * Они получают зависимости через конструктор, а конкретные классы
 * подставляются только здесь, на границе фреймворка. Благодаря этому
 * юнит-тесты домена собираются руками, без Yii и без контейнера.
 *
 * Обращения к контейнеру допустимы только в этом классе. В домене
 * и прикладных сценариях Yii::$app и Yii::$container встречаться не должны.
 */
final class DomainBootstrap implements BootstrapInterface
{
    /**
     * Регистрирует зависимости в контейнере Yii.
     *
     * Фабрики заданы замыканиями и вычисляются лениво: объект создаётся
     * в момент первого запроса зависимости. Часы берут часовой пояс
     * из настроек, поэтому пояс не зашит в код и меняется файлом.
     *
     * Контейнер вызывает замыкание с тремя аргументами, они нам не нужны,
     * поэтому в сигнатуре они не объявлены. Подсказка типа нужна, потому
     * что контейнер возвращает общий object, а часам нужен конкретный Settings.
     *
     * @param Application $app приложение, которое сейчас запускается
     *
     * @return void
     */
    public function bootstrap($app): void
    {
        $container = Yii::$container;

        // Каталог файла: src/Http/Bootstrap, поднимаемся на три уровня до корня.
        $root = dirname(__DIR__, 3);

        $container->set(Settings::class, static function () use ($root): Settings {
            return (new JsonSettingsLoader())->load($root . '/data/settings.json');
        });

        $container->set(ClockInterface::class, static function () use ($container): ClockInterface {
            /** @var Settings $settings */
            $settings = $container->get(Settings::class);

            return new SystemClock($settings->timezone);
        });

        $container->set(PromoCodeRepository::class, static function () use ($root): PromoCodeRepository {
            return new JsonPromoCodeRepository($root . '/data/promocodes.json');
        });
    }
}
