<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Infrastructure\Config;

use Dancecolor\Cart\Domain\Config\Settings;
use InvalidArgumentException;

/**
 * Загружает настройки из JSON-файла и собирает из них Settings.
 *
 * Это реальная работа: чтение файла, разбор JSON, проверка структуры
 * и типов. Все денежные значения и проценты обязаны быть строками;
 * числа в JSON отвергаются, чтобы деньги не стали float.
 * Отсутствующий ключ или явный null - ошибка конфигурации, она видна
 * сразу на старте. Проверка идёт через isset: null не является
 * валидным значением настройки, поэтому различать "нет ключа" и
 * "ключ равен null" не нужно.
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
        $fileContents = file_get_contents($path);
        if ($fileContents === false) {
            throw new InvalidArgumentException('Не удалось прочитать файл настроек: ' . $path);
        }

        $parsedSettings = json_decode($fileContents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($parsedSettings)) {
            throw new InvalidArgumentException('Файл настроек должен содержать JSON-объект.');
        }

        $delivery = $this->requireArray($parsedSettings, 'delivery');

        return new Settings(
            registeredDiscountPercent: $this->requireString($parsedSettings, 'registered_discount_percent'),
            giftThreshold: $this->requireString($parsedSettings, 'gift_threshold'),
            freeDeliveryThreshold: $this->requireString($parsedSettings, 'free_delivery_threshold'),
            giftSku: $this->requireString($parsedSettings, 'gift_sku'),
            timezone: $this->requireString($parsedSettings, 'timezone'),
            standardDeliveryPrice: $this->requireString($delivery, 'standard'),
            expressDeliveryPrice: $this->requireString($delivery, 'express')
        );
    }

    /**
     * Достаёт из массива обязательный строковый ключ.
     *
     * Числа в JSON приходят как int или float, и молча приводить их
     * к строке нельзя: это скрыло бы ошибку формата денег на входе.
     * isset покрывает и отсутствующий ключ, и явный null одной проверкой.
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
