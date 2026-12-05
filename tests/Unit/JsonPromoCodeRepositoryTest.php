<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Infrastructure\PromoCode\JsonPromoCodeRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет JSON-реализацию репозитория промокодов.
 *
 * Тесты создают временный JSON-файл с тестовыми данными,
 * загружают его в репозиторий и проверяют корректность чтения.
 */
final class JsonPromoCodeRepositoryTest extends TestCase
{
    /**
     * @var string путь до временного файла
     */
    private string $path = '';

    /**
     * Создаёт временный файл под промокоды.
     */
    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'promocodes');
        if ($path === false) {
            self::fail('Не удалось создать временный файл промокодов.');
        }

        $this->path = $path;
    }

    /**
     * Удаляет временный файл.
     */
    protected function tearDown(): void
    {
        if ($this->path !== '' && is_file($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * Находит промокод по коду.
     */
    public function testFindByExistingCode(): void
    {
        $this->writePromoCodes('[{"code":"WINTER10","percent":"10","date_from":"2026-12-01","date_to":"2026-12-31","min_total":null}]');

        $repository = new JsonPromoCodeRepository($this->path);
        $promoCode = $repository->findByCode('WINTER10');

        self::assertNotNull($promoCode);
        self::assertSame('WINTER10', $promoCode->code);
    }

    /**
     * Возвращает null для несуществующего кода.
     */
    public function testReturnsNullForMissingCode(): void
    {
        $this->writePromoCodes('[]');

        $repository = new JsonPromoCodeRepository($this->path);
        $promoCode = $repository->findByCode('NONEXISTENT');

        self::assertNull($promoCode);
    }

    /**
     * Загружает промокод с минимальной суммой.
     */
    public function testLoadsPromoCodeWithMinTotal(): void
    {
        $this->writePromoCodes('[{"code":"BIG15","percent":"15","date_from":"2026-12-01","date_to":"2026-12-31","min_total":"5000"}]');

        $repository = new JsonPromoCodeRepository($this->path);
        $promoCode = $repository->findByCode('BIG15');

        self::assertNotNull($promoCode);
        self::assertInstanceOf(\Dancecolor\Cart\Domain\Money\Money::class, $promoCode->minTotal);
        self::assertTrue($promoCode->minTotal->equals(\Dancecolor\Cart\Domain\Money\Money::fromString('5000')));
    }

    /**
     * Загружает промокод без минимальной суммы.
     */
    public function testLoadsPromoCodeWithoutMinTotal(): void
    {
        $this->writePromoCodes('[{"code":"WINTER10","percent":"10","date_from":"2026-12-01","date_to":"2026-12-31","min_total":null}]');

        $repository = new JsonPromoCodeRepository($this->path);
        $promoCode = $repository->findByCode('WINTER10');

        self::assertNotNull($promoCode);
        self::assertNull($promoCode->minTotal);
    }

    /**
     * Падает при недоступном файле.
     */
    public function testThrowsOnUnreadableFile(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new JsonPromoCodeRepository('/nonexistent/path/promocodes.json');
    }

    /**
     * Записывает содержимое во временный файл.
     *
     * @param string $json содержимое файла
     */
    private function writePromoCodes(string $json): void
    {
        file_put_contents($this->path, $json);
    }
}
