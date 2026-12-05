<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Infrastructure\Config;

use Dancecolor\Cart\Domain\Catalog\Sku;
use Dancecolor\Cart\Domain\Config\Settings;
use Dancecolor\Cart\Domain\Money\Money;
use Dancecolor\Cart\Domain\Money\Percent;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Загружает настройки из JSON-файла и собирает типизированный `Settings`.
 *
 * Это и есть настоящая работа: чтение файла, разбор JSON, проверка
 * структуры и типов. Денежные значения и проценты обязаны быть строками;
 * числа в JSON отвергаются, чтобы деньги не превратились во float.
 * Отсутствующий ключ или явный `null` — ошибка конфигурации, видна сразу
 * на старте. Проверка через `isset`: `null` не является валидным
 * значением настройки, поэтому различать "нет ключа" и "ключ равен null"
 * не надо.
 *
 * Контракт ошибок один: `InvalidArgumentException`, битый JSON оборачиваю
 * в тот же тип.
 */
final class JsonSettingsLoader
{
    /**
     * Читает файл и возвращает готовый объект настроек.
     *
     * @param string $path путь до settings.json
     *
     * @return Settings собранные настройки
     *
     * @throws InvalidArgumentException если файл не читается или структура неверна
     */
    public function load(string $path): Settings
    {
        // is_file + is_readable отсекают отсутствующий путь, каталог вместо файла
        // и запрещённые права без PHP-warning. Проверка false остаётся на гонку.
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Не удалось прочитать файл настроек: ' . $path);
        }

        $fileContents = file_get_contents($path);
        if ($fileContents === false) {
            throw new InvalidArgumentException('Не удалось прочитать файл настроек: ' . $path);
        }

        try {
            $parsedSettings = json_decode($fileContents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(
                'Файл настроек не является валидным JSON: ' . $exception->getMessage(),
                0,
                $exception
            );
        }

        if (!is_array($parsedSettings)) {
            throw new InvalidArgumentException('Файл настроек должен содержать JSON-объект.');
        }

        $delivery = $this->requireArray($parsedSettings, 'delivery');

        try {
            return new Settings(
                registeredDiscount: Percent::fromString($this->requireString($parsedSettings, 'registered_discount_percent')),
                giftThreshold: Money::fromString($this->requireString($parsedSettings, 'gift_threshold')),
                freeDeliveryThreshold: Money::fromString($this->requireString($parsedSettings, 'free_delivery_threshold')),
                giftSku: Sku::fromString($this->requireString($parsedSettings, 'gift_sku')),
                timezone: $this->requireString($parsedSettings, 'timezone'),
                standardDeliveryPrice: Money::fromString($this->requireString($delivery, 'standard')),
                expressDeliveryPrice: Money::fromString($this->requireString($delivery, 'express'))
            );
        } catch (Throwable $exception) {
            throw new InvalidArgumentException(
                'Некорректное значение настроек: ' . $exception->getMessage(),
                0,
                $exception
            );
        }
    }

    /**
     * Достаёт из массива обязательный строковый ключ.
     *
     * isset покрывает и отсутствующий ключ, и явный null одной проверкой:
     * null не является валидным значением настройки.
     *
     * @param array<array-key, mixed> $source разобранный JSON или его часть
     * @param string $key имя ключа
     *
     * @return string значение ключа
     *
     * @throws InvalidArgumentException если ключ отсутствует, равен null или не строка
     */
    private function requireString(array $source, string $key): string
    {
        if (!isset($source[$key]) || !is_string($source[$key])) {
            throw new InvalidArgumentException('Ключ настроек должен быть строкой: ' . $key);
        }

        return $source[$key];
    }

    /**
     * Достаёт из массива обязательный вложенный объект.
     *
     * @param array<array-key, mixed> $source разобранный JSON
     * @param string $key имя ключа
     *
     * @return array<array-key, mixed> вложенный объект
     *
     * @throws InvalidArgumentException если ключ отсутствует, равен null или не объект
     */
    private function requireArray(array $source, string $key): array
    {
        if (!isset($source[$key]) || !is_array($source[$key])) {
            throw new InvalidArgumentException('Ключ настроек должен быть объектом: ' . $key);
        }

        return $source[$key];
    }
}
