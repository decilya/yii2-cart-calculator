<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Infrastructure\PromoCode;

use Dancecolor\Cart\Domain\Contract\PromoCodeRepository;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Domain\PromoCode\PromoCode;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * JSON-реализация репозитория промокодов.
 *
 * Читает данные из файла promocodes.json и преобразует их в доменные
 * объекты. Файл загружается один раз при создании репозитория, чтобы
 * не читать диск при каждом запросе. В тестах можно подменить путь
 * на временный файл.
 *
 * Парсинг строк в даты живёт здесь, а не в VO: часовой пояс берётся
 * из настроек магазина, а VO не должен знать про инфраструктуру.
 */
final class JsonPromoCodeRepository implements PromoCodeRepository
{
    /**
     * @var PromoCode[] промокоды, индексированные по коду
     */
    private array $promoCodes = [];

    /**
     * Создаёт репозиторий и загружает данные из файла.
     *
     * @param string $path путь до файла promocodes.json
     *
     * @throws InvalidArgumentException если файл не читается или структура неверна
     */
    public function __construct(string $path)
    {
        $this->load($path);
    }

    /**
     * Читает файл и парсит данные.
     *
     * @param string $path путь до файла
     *
     * @throws InvalidArgumentException если файл не читается
     * @throws \Exception
     */
    private function load(string $path): void
    {
        $fileContents = @file_get_contents($path);
        if ($fileContents === false) {
            throw new InvalidArgumentException('Не удалось прочитать файл промокодов: ' . $path);
        }

        $rawEntries = json_decode($fileContents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($rawEntries)) {
            throw new InvalidArgumentException('Файл промокодов должен содержать JSON-массив.');
        }

        $moscow = new DateTimeZone('Europe/Moscow');

        foreach ($rawEntries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            try {
                $this->promoCodes[$entry['code']] = new PromoCode(
                    code: trim($entry['code']),
                    percent: Percent::fromString((string)($entry['percent'] ?? '0')),
                    dateFrom: new DateTimeImmutable($entry['date_from'] . ' 00:00:00', $moscow),
                    dateTo: new DateTimeImmutable($entry['date_to'] . ' 23:59:59', $moscow),
                    minTotal: isset($entry['min_total']) && is_string($entry['min_total'])
                        ? Money::fromString($entry['min_total'])
                        : null
                );
            } catch (\Exception $exception) {
                throw new InvalidArgumentException(
                    'Некорректная запись промокода: ' . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }
    }

    /**
     * Ищет промокод по коду.
     *
     * @param string $code код промокода
     *
     * @return ?PromoCode промокод или null, если не найден
     */
    public function findByCode(string $code): ?PromoCode
    {
        return $this->promoCodes[$code] ?? null;
    }
}
