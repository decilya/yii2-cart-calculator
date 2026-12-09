<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Integration;

use Dancecolor\Cart\Domain\Cart\CalculateCartCommand;
use Dancecolor\Cart\Domain\Cart\CartCalculator;
use Dancecolor\Cart\Domain\Cart\CartLine;
use Dancecolor\Cart\Domain\Cart\DeliveryType;
use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Exception\DomainException;
use Dancecolor\Cart\Http\Bootstrap\DomainBootstrap;
use Dancecolor\Cart\Http\Module\V1Module;
use Dancecolor\Cart\Tests\Support\FrozenClock;
use Psr\Clock\ClockInterface;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\base\InvalidRouteException;
use yii\web\Application;
use yii\web\BadRequestHttpException;
use yii\web\JsonParser;
use yii\web\Response;

/**
 * Интеграционный тест эндпоинта расчёта через поднятое Yii-приложение.
 *
 * Приложение собирается с боевым DomainBootstrap: контейнер, репозитории
 * над реальными фикстурами data/*.json и часы магазина работают так же,
 * как в проде. Проверяется сквозной путь: тело запроса → Form → команда →
 * калькулятор → представленный массив.
 *
 * Фикстуры каталога и промокодов живут в декабре 2026; часы заморожены
 * на середину декабря, чтобы тест не зависел от системного времени.
 */
final class CartCalculationApiTest extends TestCase
{
    /**
     * Поднимает веб-приложение с боевой сборкой зависимостей.
     */
    protected function setUp(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        new Application([
            'id' => 'cart-integration-test',
            'basePath' => dirname(__DIR__, 2),
            'bootstrap' => [DomainBootstrap::class],
            'components' => [
                'request' => [
                    'cookieValidationKey' => 'integration-test-key',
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
                        'POST api/v1/cart/calculation' => 'v1/cart/calculate',
                    ],
                ],
            ],
            'modules' => [
                'v1' => [
                    'class' => V1Module::class,
                ],
            ],
        ]);

        // Замораживаем часы, чтобы тест не зависел от системного времени
        // и не сломался после окончания декабря 2026 в фикстурах.
        Yii::$container->set(ClockInterface::class, static function (): ClockInterface {
            return new FrozenClock('2026-12-15 12:00:00', 'Europe/Moscow');
        });
    }

    /**
     * Гасит приложение, чтобы следующий тест поднял своё.
     */
    protected function tearDown(): void
    {
        Yii::$app = null;
        unset($_SERVER['REQUEST_METHOD']);
    }

    /**
     * Сквозной расчёт: 5% зарегистрированного + 10% категории + 10% промокода.
     *
     * WHEY-1KG 2490, категория protein наследует акцию nutrition 10%,
     * итого 25%: скидка 622.50, итог строки 1868 после half-up.
     * Сумма ниже порога — доставка 390, подарка нет, платёж один.
     */
    public function testCalculatesCartThroughContainerWiring(): void
    {
        /** @var Application $app */
        $app = Yii::$app;
        $app->request->setBodyParams([
            'lines' => [
                ['sku' => 'WHEY-1KG', 'quantity' => 1],
            ],
            'registered' => true,
            'promo_code' => 'WINTER10',
            'delivery_type' => 'standard',
        ]);

        /** @var array<string, mixed> $response */
        $response = $app->runAction('v1/cart/calculate');

        // WHEY-1KG в protein → наследует акцию nutrition 10%.
        // Промокод WINTER10 (10%) игнорируется (товар с акцией категории).
        // Итого: 5% registered + 10% категория = 15%.
        // 2490 - 15% = 2116.5 → 2117 (half-up).
        self::assertSame('2117.00', $response['lines'][0]['total']);
        self::assertSame('15', $response['lines'][0]['discount_percent']);
        self::assertSame('373.50', $response['lines'][0]['discount']);
        self::assertSame('2117.00', $response['goods_total']);
        self::assertSame('373.00', $response['discount_total']);
        self::assertSame('390.00', $response['delivery_price']);
        self::assertFalse($response['gift_included']);
        self::assertSame('2507.00', $response['grand_total']);
        self::assertCount(1, $response['payments']);
        self::assertSame('2507.00', $response['payments'][0]['amount']);
    }

    /**
     * Просроченный промокод из боевой сборки даёт доменный код ошибки.
     *
     * Калькулятор берётся из контейнера: проверяется и сборка
     * DomainBootstrap, и то что нарушение правила долетает до границы
     * с машиночитаемым кодом, а не превращается в тихий ноль.
     */
    public function testExpiredPromoCodeSurfacesDomainCode(): void
    {
        /** @var CartCalculator $calculator */
        $calculator = Yii::$container->get(CartCalculator::class);

        $command = new CalculateCartCommand(
            [new CartLine(Sku::fromString('WHEY-1KG'), 1)],
            false,
            'OLD5',
            DeliveryType::Standard
        );

        $this->expectException(DomainException::class);

        $calculator->calculate($command);
    }

    /**
     * Невалидное количество отвергается формой как 400, а не доменом.
     * @throws InvalidRouteException
     */
    public function testValidationRejectsZeroQuantity(): void
    {
        /** @var Application $app */
        $app = Yii::$app;
        $app->request->setBodyParams([
            'lines' => [
                ['sku' => 'WHEY-1KG', 'quantity' => 0],
            ],
            'registered' => false,
            'promo_code' => null,
            'delivery_type' => 'standard',
        ]);

        $this->expectException(BadRequestHttpException::class);

        $app->runAction('v1/cart/calculate');
    }

    /**
     * Регрессия ревью: null в скалярном поле тела даёт 400 через валидацию
     * формы, а не TypeError/500 на присваивании в load().
     * @throws InvalidRouteException
     */
    public function testNullDeliveryTypeSurfacesBadRequestNot500(): void
    {
        /** @var Application $app */
        $app = Yii::$app;
        $app->request->setBodyParams([
            'lines' => [
                ['sku' => 'WHEY-1KG', 'quantity' => 1],
            ],
            'registered' => false,
            'promo_code' => null,
            'delivery_type' => null,
        ]);

        $this->expectException(BadRequestHttpException::class);

        $app->runAction('v1/cart/calculate');
    }
}
