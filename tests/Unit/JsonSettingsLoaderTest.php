<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Infrastructure\Config\JsonSettingsLoader;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет загрузку настроек из JSON.
 *
 * Настройки пишутся во временный файл, он удаляется после каждого теста.
 * Регрессии: числа в JSON не проходят там, где ожидается строка;
 * битый процент падает при загрузке, а не при первом расчёте.
 */
final class JsonSettingsLoaderTest extends TestCase
{
    /**
     * @var string путь до временного файла настроек
     */
    private string $path;

    /**
     * Создаёт временный файл под настройки.
     */
    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'settings');
        if ($path === false) {
            self::fail('Не удалось создать временный файл настроек.');
        }

        $this->path = $path;
    }

    /**
     * Удаляет временный файл, чтобы тесты не мусорили.
     */
    protected function tearDown(): void
    {
        if (isset($this->path) && is_file($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * Корректный файл читается, деньги и проценты типизированы.
     */
    public function testValidSettingsAreLoaded(): void
    {
        $this->writeSettings('{"registered_discount_percent":"5","gift_threshold":"5000","free_delivery_threshold":"5000","gift_sku":"SHAKER-01","delivery":{"standard":"390","express":"790"},"timezone":"Europe/Moscow"}');

        $settings = (new JsonSettingsLoader())->load($this->path);

        self::assertTrue($settings->registeredDiscount->equals(Percent::fromString('5')));
        self::assertTrue($settings->standardDeliveryPrice->equals(Money::fromString('390')));
        self::assertSame('Europe/Moscow', $settings->timezone);
    }

    /**
     * Отсутствующий ключ падает при загрузке.
     */
    public function testMissingKeyIsRejected(): void
    {
        $this->writeSettings('{"registered_discount_percent":"5"}');

        $this->expectException(InvalidArgumentException::class);

        (new JsonSettingsLoader())->load($this->path);
    }

    /**
     * Число вместо строки не принимается: деньги не должны стать float.
     */
    public function testNumericValueIsRejected(): void
    {
        $this->writeSettings('{"registered_discount_percent":5,"gift_threshold":"5000","free_delivery_threshold":"5000","gift_sku":"SHAKER-01","delivery":{"standard":"390","express":"790"},"timezone":"Europe/Moscow"}');

        $this->expectException(InvalidArgumentException::class);

        (new JsonSettingsLoader())->load($this->path);
    }

    /**
     * Регрессия: битый процент падает при загрузке настроек.
     */
    public function testInvalidPercentIsRejectedAtLoad(): void
    {
        $this->writeSettings('{"registered_discount_percent":"abc","gift_threshold":"5000","free_delivery_threshold":"5000","gift_sku":"SHAKER-01","delivery":{"standard":"390","express":"790"},"timezone":"Europe/Moscow"}');

        $this->expectException(InvalidArgumentException::class);

        (new JsonSettingsLoader())->load($this->path);
    }

    /**
     * Регрессия: битый JSON — InvalidArgumentException, а не голый JsonException.
     */
    public function testMalformedJsonIsRejected(): void
    {
        $this->writeSettings('{invalid');

        $this->expectException(InvalidArgumentException::class);

        (new JsonSettingsLoader())->load($this->path);
    }

    /**
     * Записывает содержимое во временный файл настроек.
     *
     * @param string $json содержимое файла
     */
    private function writeSettings(string $json): void
    {
        file_put_contents($this->path, $json);
    }
}
