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
use JsonException;
use Throwable;

/**
 * JSON-реализация репозитория промокодов.
 *
 * Пояс магазина приходит через конструктор из настроек. Код нормализуется
 * один раз и одинаково идёт и в индекс, и в VO: запись с пробелами по краям
 * находится по очищенному коду. Некорректная запись падает при загрузке,
 * а не превращается в промокод с нулевым процентом.
 * Контракт ошибок один: InvalidArgumentException, битый JSON оборачивается.
 */
final class JsonPromoCodeRepository implements PromoCodeRepository
{
    /**
     * @var PromoCode[] промокоды, индексированные по нормализованному коду
     */
    private array $promoCodes = [];

    /**
     * @var DateTimeZone пояс магазина для границ срока действия
     */
    private DateTimeZone $timezone;

    /**
     * Создаёт репозиторий: проверяет пояс и загружает файл промокодов.
     *
     * @param string $path путь до promocodes.json
     * @param string $timezone идентификатор пояса из настроек
     *
     * @throws InvalidArgumentException если пояс, файл или структура неверны
     */
    public function __construct(string $path, string $timezone)
    {
        try {
            $this->timezone = new DateTimeZone($timezone);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Некорректный часовой пояс промокодов: ' . $timezone, 0, $exception);
        }

        $this->load($path);
    }

    /**
     * Читает файл и разбирает записи. Ловится Throwable, а не Exception:
     * TypeError и ValueError от невалидных данных тоже ошибка конфигурации.
     *
     * @param string $path путь до файла
     *
     * @throws InvalidArgumentException если файл не читается или запись неверна
     */
    private function load(string $path): void
    {
        // is_file + is_readable отсекают отсутствующий путь, каталог вместо файла
        // и запрещённые права без PHP-warning. Проверка false остаётся на гонку.
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Не удалось прочитать файл промокодов: ' . $path);
        }

        $fileContents = file_get_contents($path);
        if ($fileContents === false) {
            throw new InvalidArgumentException('Не удалось прочитать файл промокодов: ' . $path);
        }

        try {
            $promoEntries = json_decode($fileContents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(
                'Файл промокодов не является валидным JSON: ' . $exception->getMessage(),
                0,
                $exception
            );
        }

        if (!is_array($promoEntries)) {
            throw new InvalidArgumentException('Файл промокодов должен содержать JSON-массив.');
        }

        foreach ($promoEntries as $position => $promoEntry) {
            if (!is_array($promoEntry)) {
                throw new InvalidArgumentException('Запись промокода должна быть объектом, позиция ' . $position);
            }

            try {
                $code = trim($this->requireString($promoEntry, 'code'));
                if ($code === '') {
                    throw new InvalidArgumentException('Код промокода не может быть пустым.');
                }

                // min_total: null легален (порога нет), поэтому array_key_exists.
                $minTotal = array_key_exists('min_total', $promoEntry) && $promoEntry['min_total'] !== null
                    ? Money::fromString($this->requireString($promoEntry, 'min_total'))
                    : null;

                $this->promoCodes[$code] = new PromoCode(
                    code: $code,
                    percent: Percent::fromString($this->requireString($promoEntry, 'percent')),
                    dateFrom: $this->parseDate($promoEntry, 'date_from'),
                    dateTo: $this->parseDate($promoEntry, 'date_to')->setTime(23, 59, 59),
                    minTotal: $minTotal
                );
            } catch (Throwable $exception) {
                throw new InvalidArgumentException(
                    'Некорректная запись промокода на позиции ' . $position . ': ' . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }
    }

    /**
     * Разбирает дату в полночь пояса магазина, отвергая несуществующие даты.
     *
     * @param array<array-key, mixed> $source запись промокода
     * @param string $key имя ключа даты
     *
     * @return DateTimeImmutable полночь даты в поясе магазина
     *
     * @throws InvalidArgumentException если ключ не строка или дата невалидна
     */
    private function parseDate(array $source, string $key): DateTimeImmutable
    {
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $this->requireString($source, $key), $this->timezone);
        $parseErrors = DateTimeImmutable::getLastErrors();

        if ($parsedDate === false || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))) {
            throw new InvalidArgumentException('Дата должна быть валидной строкой Y-m-d: ' . $key);
        }

        return $parsedDate;
    }

    /**
     * Обязательный строковый ключ; null не легален, поэтому isset.
     *
     * @param array<array-key, mixed> $source запись промокода
     * @param string $key имя ключа
     *
     * @return string значение ключа
     *
     * @throws InvalidArgumentException если ключ отсутствует или не строка
     */
    private function requireString(array $source, string $key): string
    {
        if (!isset($source[$key]) || !is_string($source[$key])) {
            throw new InvalidArgumentException('Ключ промокода должен быть строкой: ' . $key);
        }

        return $source[$key];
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
