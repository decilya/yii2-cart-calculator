<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Infrastructure\PromoCode\JsonPromoCodeRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет JSON-репозиторий промокодов.
 *
 * Регрессии: код с пробелами находится по очищенному коду (индекс и VO
 * нормализуются одинаково), отсутствующий процент падает, а не становится
 * нулём, min_total null остаётся семантическим null.
 */
final class JsonPromoCodeRepositoryTest extends TestCase
{
    /**
     * @var string путь до временного файла промокодов
     */
    private string $path;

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
        if (isset($this->path) && is_file($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * Находит промокод по коду.
     */
    public function testFindByExistingCode(): void
    {
        $this->writePromoCodes('[{"code":"WINTER10","percent":"10","date_from":"2026-12-01","date_to":"2026-12-31","min_total":null}]');

        $promoCode = $this->repository()->findByCode('WINTER10');

        self::assertNotNull($promoCode);
        self::assertSame('WINTER10', $promoCode->code);
        self::assertNull($promoCode->minTotal);
    }

    /**
     * Регрессия: запись с пробелами по краям находится по очищенному коду.
     */
    public function testWhitespaceCodeIsNormalizedForLookup(): void
    {
        $this->writePromoCodes('[{"code":"  WINTER10  ","percent":"10","date_from":"2026-12-01","date_to":"2026-12-31","min_total":null}]');

        $promoCode = $this->repository()->findByCode('WINTER10');

        self::assertNotNull($promoCode);
        self::assertSame('WINTER10', $promoCode->code);
    }

    /**
     * Несуществующий код — null, это семантика поиска.
     */
    public function testReturnsNullForMissingCode(): void
    {
        $this->writePromoCodes('[]');

        self::assertNull($this->repository()->findByCode('NONEXISTENT'));
    }

    /**
     * Минимальная сумма читается как Money.
     */
    public function testLoadsPromoCodeWithMinTotal(): void
    {
        $this->writePromoCodes('[{"code":"BIG15","percent":"15","date_from":"2026-12-01","date_to":"2026-12-31","min_total":"5000"}]');

        $minTotal = $this->repository()->findByCode('BIG15')?->minTotal;

        self::assertNotNull($minTotal);
        self::assertTrue($minTotal->equals(Money::fromString('5000')));
    }

    /**
     * Регрессия: отсутствующий процент — ошибка конфигурации, не ноль.
     */
    public function testMissingPercentIsRejected(): void
    {
        $this->writePromoCodes('[{"code":"BIG15","date_from":"2026-12-01","date_to":"2026-12-31","min_total":null}]');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия: отсутствующий код падает, а не индексируется пустой строкой.
     */
    public function testMissingCodeIsRejected(): void
    {
        $this->writePromoCodes('[{"percent":"10","date_from":"2026-12-01","date_to":"2026-12-31","min_total":null}]');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Регрессия: битый JSON — InvalidArgumentException, а не голый JsonException.
     */
    public function testMalformedJsonIsRejected(): void
    {
        $this->writePromoCodes('{invalid');

        $this->expectException(InvalidArgumentException::class);

        $this->repository();
    }

    /**
     * Недоступный файл — ошибка конфигурации.
     */
    public function testThrowsOnUnreadableFile(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new JsonPromoCodeRepository('/nonexistent/path/promocodes.json', 'Europe/Moscow');
    }

    /**
     * Собирает репозиторий с поясом магазина.
     *
     * @return JsonPromoCodeRepository репозиторий над временным файлом
     */
    private function repository(): JsonPromoCodeRepository
    {
        return new JsonPromoCodeRepository($this->path, 'Europe/Moscow');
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
