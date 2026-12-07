<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Bootstrap;

use Dancecolor\Cart\Domain\Cart\CartCalculator;
use Dancecolor\Cart\Domain\Config\Settings;
use Dancecolor\Cart\Domain\Contract\CatalogRepository;
use Dancecolor\Cart\Domain\Contract\DiscountResolver;
use Dancecolor\Cart\Domain\Contract\PromoCodeRepository;
use Dancecolor\Cart\Domain\Discount\CategoryDiscountResolver;
use Dancecolor\Cart\Domain\Money\HalfUpToRuble;
use Dancecolor\Cart\Domain\Money\RoundingPolicy;
use Dancecolor\Cart\Infrastructure\Catalog\JsonCatalogRepository;
use Dancecolor\Cart\Infrastructure\Clock\SystemClock;
use Dancecolor\Cart\Infrastructure\Config\JsonSettingsLoader;
use Dancecolor\Cart\Infrastructure\PromoCode\JsonPromoCodeRepository;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Yii;
use yii\base\Application;
use yii\base\BootstrapInterface;

/**
 * Сборка зависимостей: единственное место, где интерфейсы связываются
 * с конкретными реализациями.
 *
 * Домен и прикладной слой не знают, откуда берутся настройки, часы,
 * каталог и промокоды. Получают их через конструктор, а конкретные
 * классы подставляются только здесь, на границе с фреймворком.
 * Благодаря этому юнит-тесты домена собираются руками, без Yii
 * и без контейнера.
 *
 * Обращения к контейнеру допустимы только в этом классе. В домене
 * и прикладных сценариях `Yii::$app` и `Yii::$container` встречаться
 * не должны. Пояс магазина беру из настроек и передаю репозиториям
 * и часам, чтобы даты акций и "сейчас" жили в одном поясе.
 */
final class DomainBootstrap implements BootstrapInterface
{
    /**
     * Регистрирует зависимости в контейнере Yii ленивыми фабриками.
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

        $container->set(CatalogRepository::class, static function () use ($container, $root): CatalogRepository {
            /** @var Settings $settings */
            $settings = $container->get(Settings::class);

            $catalogRepository = new JsonCatalogRepository($root . '/data/catalog.json', $settings->timezone);

            // Подарочный артикул из настроек обязан существовать в каталоге:
            // битая ссылка — ошибка конфигурации, видна на старте, а не 500
            // на запросе, когда корзина доросла до порога подарка.
            if ($catalogRepository->findBySku($settings->giftSku) === null) {
                throw new InvalidArgumentException(
                    'Подарочный товар из настроек не найден в каталоге: ' . $settings->giftSku->value
                );
            }

            return $catalogRepository;
        });

        $container->set(PromoCodeRepository::class, static function () use ($container, $root): PromoCodeRepository {
            /** @var Settings $settings */
            $settings = $container->get(Settings::class);

            return new JsonPromoCodeRepository($root . '/data/promocodes.json', $settings->timezone);
        });

        // Политика округления одна на весь проект: half-up до рубля.
        // Строка класса вместо фабрики — контейнер Yii создаёт её сам.
        $container->set(RoundingPolicy::class, HalfUpToRuble::class);

        $container->set(DiscountResolver::class, static function () use ($container): DiscountResolver {
            /** @var CatalogRepository $catalogRepository */
            $catalogRepository = $container->get(CatalogRepository::class);

            return new CategoryDiscountResolver($catalogRepository);
        });

        $container->set(CartCalculator::class, static function () use ($container): CartCalculator {
            /** @var CatalogRepository $catalogRepository */
            $catalogRepository = $container->get(CatalogRepository::class);
            /** @var PromoCodeRepository $promoCodeRepository */
            $promoCodeRepository = $container->get(PromoCodeRepository::class);
            /** @var Settings $settings */
            $settings = $container->get(Settings::class);
            /** @var DiscountResolver $discountResolver */
            $discountResolver = $container->get(DiscountResolver::class);
            /** @var RoundingPolicy $roundingPolicy */
            $roundingPolicy = $container->get(RoundingPolicy::class);
            /** @var ClockInterface $clock */
            $clock = $container->get(ClockInterface::class);

            return new CartCalculator(
                $catalogRepository,
                $promoCodeRepository,
                $settings,
                $discountResolver,
                $roundingPolicy,
                $clock
            );
        });
    }
}
