<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Form;

use Dancecolor\Cart\Domain\Cart\CalculateCartCommand;
use Dancecolor\Cart\Domain\Cart\CartLine;
use Dancecolor\Cart\Domain\Cart\DeliveryType;
use Dancecolor\Cart\Domain\Catalog\Sku;
use LogicException;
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
     * @var mixed сырой флаг зарегистрированного; strict-правило отвергает не-bool.
     *            Упрощение тестового: флаг приходит из тела запроса без аутентификации.
     *            В реальном проекте признак зарегистрированности берётся из сессии
     *            пользователя, а не из тела — клиентскому утверждению здесь верить нельзя.
     */
    public $registered = false;

    /**
     * @var mixed сырой код промокода; тип проверяет string-правило, а не load.
     *            Типизированное свойство бросало бы TypeError до валидации
     *            (500 вместо 400) на массиве/объекте в теле запроса.
     *            null здесь осмыслен: "промокод не введён", в домен уходит как ?string.
     */
    public $promo_code = null;

    /**
     * @var mixed сырой тип доставки; required + strict in отвергают пропуск
     *            поля, null и любой тип кроме строк 'standard'/'express'.
     *            Дефолт null — маркер "поле не передано", чтобы required реально
     *            срабатывал; в домен null не попадает (toCommand бросит LogicException).
     */
    public $delivery_type = null;

    /**
     * Правила валидации и нормализации тела запроса.
     *
     * @return array<array-key, mixed> список правил Yii
     */
    public function rules(): array
    {
        return [
            [['lines'], 'required', 'message' => 'Строки корзины обязательны.'],
            [['lines'], 'validateLines'],
            [['registered'], 'boolean', 'trueValue' => true, 'falseValue' => false, 'strict' => true,
                'message' => 'Признак зарегистрированного покупателя должен быть true или false.'],
            [['promo_code'], 'string', 'max' => 64,
                'message' => 'Промокод должен быть строкой.',
                'tooLong' => 'Промокод не может быть длиннее 64 символов.'],
            [['promo_code'], 'filter', 'filter' => [$this, 'normalizePromoCode']],
            [['delivery_type'], 'required', 'message' => 'Тип доставки обязателен.'],
            [['delivery_type'], 'in', 'range' => ['standard', 'express'], 'strict' => true,
                'message' => 'Тип доставки должен быть standard или express.'],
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
        // toCommand() вызывается только после успешного validate(). Проверки
        // ниже — не подстраховка, а падение при нарушении контракта: вызов до
        // валидации — баг сборщика, он обязан бросить LogicException, а не молча
        // превратить мусор в null, false или пустую корзину.
        if (!is_array($this->lines)) {
            throw new LogicException('toCommand() вызван до validate(): строки корзины не проверены.');
        }
        if (!is_bool($this->registered)) {
            throw new LogicException('toCommand() вызван до validate(): флаг registered не проверен.');
        }
        if ($this->promo_code !== null && !is_string($this->promo_code)) {
            throw new LogicException('toCommand() вызван до validate(): промокод не проверен.');
        }
        if (!is_string($this->delivery_type)) {
            throw new LogicException('toCommand() вызван до validate(): тип доставки не проверен.');
        }

        $cartLines = [];
        foreach ($this->lines as $line) {
            $cartLines[] = new CartLine(Sku::fromString($line['sku']), (int)$line['quantity']);
        }


        return new CalculateCartCommand(
            $cartLines,
            (bool)$this->registered,
            $this->promo_code,
            DeliveryType::from((string)$this->delivery_type)
        );
    }
}
