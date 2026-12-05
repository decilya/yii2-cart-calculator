<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Form;

use Dancecolor\Cart\Domain\Cart\CalculateCartCommand;
use Dancecolor\Cart\Domain\Cart\CartLine;
use Dancecolor\Cart\Domain\Cart\DeliveryType;
use Dancecolor\Cart\Domain\Catalog\Sku;
use yii\base\Model;

/**
 * Форма запроса расчёта корзины.
 *
 * Вся валидация и нормализация входного тела живёт здесь, по конвенции
 * проекта: контроллер вызывает `validate()` и только потом `toCommand()`.
 * Домен про JSON не знает и форму запроса не проверяет, сборщик команды
 * не повторяет работу валидатора.
 *
 * Контракт тела запроса в snake_case: lines, registered, promo_code,
 * delivery_type. promo_code нормализуется фильтром в `rules()`: пустая
 * строка и пробелы по краям превращаются в `null`, что равносильно
 * "промокода нет". `toCommand()` читает уже готовый атрибут без
 * повторных преобразований.
 */
final class CalculateCartForm extends Model
{
    /**
     * @var mixed сырые строки корзины; тип проверяет validateLines, а не load
     */
    public $lines = null;

    /**
     * @var mixed сырой флаг зарегистрированного; strict-правило отвергает не-bool
     */
    public $registered = false;

    /**
     * @var ?string код промокода, null если не передан или пуст
     */
    public ?string $promo_code = null;

    /**
     * @var string тип доставки: standard или express
     */
    public string $delivery_type = 'standard';

    /**
     * Правила валидации и нормализации тела запроса.
     *
     * @return array<array-key, mixed> список правил Yii
     */
    public function rules(): array
    {
        return [
            [['lines'], 'required'],
            [['lines'], 'validateLines'],
            [['registered'], 'boolean', 'trueValue' => true, 'falseValue' => false, 'strict' => true],
            [['promo_code'], 'string', 'max' => 64],
            [['promo_code'], 'filter', 'filter' => [$this, 'normalizePromoCode']],
            [['delivery_type'], 'required'],
            [['delivery_type'], 'in', 'range' => ['standard', 'express']],
        ];
    }

    /**
     * Нормализует код промокода: пустая строка и пробелы превращаются
     * в null. Вызывается фильтром Yii до остальной валидации.
     *
     * @param ?string $value сырой код из запроса
     *
     * @return ?string нормализованный код или null
     */
    public function normalizePromoCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Проверяет структуру строк корзины.
     *
     * Каждая строка — объект с непустым артикулом и целым количеством
     * от 1 до 999. Количество приходит из JSON числом или цифровой
     * строкой, оба варианта легальны; остальное отвергается.
     *
     * @param string $attribute имя проверяемого атрибута
     * @param mixed $params параметры правила; Yii2 передаёт null, если
     *                      params не указаны в правиле
     *
     * @return void
     */
    public function validateLines(string $attribute, $params): void
    {
        $lines = $this->$attribute;
        if (!is_array($lines)) {
            $this->addError($attribute, 'Строки корзины должны быть массивом.');

            return;
        }

        foreach ($lines as $position => $line) {
            if (!is_array($line)) {
                $this->addError($attribute, 'Строка корзины на позиции ' . $position . ' должна быть объектом.');
                continue;
            }

            if (!isset($line['sku']) || !is_string($line['sku']) || trim($line['sku']) === '') {
                $this->addError($attribute, 'Артикул строки ' . $position . ' должен быть непустой строкой.');
            }

            $quantity = $line['quantity'] ?? null;
            $quantityValid = (is_int($quantity) || (is_string($quantity) && ctype_digit($quantity)))
                && $quantity >= 1
                && $quantity <= 999;
            if (!$quantityValid) {
                $this->addError($attribute, 'Количество строки ' . $position . ' должно быть целым числом от 1 до 999.');
            }
        }
    }

    /**
     * Собирает доменную команду из проверенных атрибутов.
     *
     * Вызывается только после успешного validate(): атрибуты уже
     * нормализованы и проверены, повторных преобразований нет.
     * promo_code приходит как null или непустая обрезанная строка —
     * ровно то, что ждёт CalculateCartCommand.
     *
     * @return CalculateCartCommand команда расчёта корзины
     */
    public function toCommand(): CalculateCartCommand
    {
        $cartLines = [];
        // Валидация гарантирует, что lines — массив; is_array нужен
        // только статическому анализу, который не видит контракт validate().
        if (is_array($this->lines)) {
            foreach ($this->lines as $line) {
                $cartLines[] = new CartLine(Sku::fromString($line['sku']), (int)$line['quantity']);
            }
        }

        return new CalculateCartCommand(
            $cartLines,
            (bool)$this->registered,
            $this->promo_code,
            DeliveryType::from($this->delivery_type)
        );
    }
}
