<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Tests\Unit;

use Dancecolor\Cart\Domain\Cart\DeliveryType;
use Dancecolor\Cart\Http\Form\CalculateCartForm;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет валидацию и нормализацию тела запроса расчёта.
 *
 * Форма — единственное место, где живёт валидация входа, поэтому её
 * правила покрыты отдельно от интеграционного теста: пустые и битые
 * строки корзины, границы количества, нормализация промокода,
 * ограничение типа доставки, булев флаг зарегистрированного покупателя.
 */
final class CalculateCartFormTest extends TestCase
{
    /**
     * Корректное тело проходит валидацию и собирается в команду.
     */
    public function testValidBodyPassesAndBuildsCommand(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 2]],
            'registered' => true,
            'promo_code' => 'WINTER10',
            'delivery_type' => 'express',
        ]);

        self::assertTrue($form->validate());

        $command = $form->toCommand();
        self::assertCount(1, $command->lines);
        self::assertSame('WHEY-1KG', $command->lines[0]->sku->value);
        self::assertSame(2, $command->lines[0]->quantity);
        self::assertTrue($command->registered);
        self::assertSame('WINTER10', $command->promoCode);
        self::assertSame(DeliveryType::Express, $command->deliveryType);
    }

    /**
     * Пустой список строк отвергается правилом required.
     */
    public function testEmptyLinesAreRejected(): void
    {
        $form = $this->form(['lines' => []]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('lines', $form->errors);
    }

    /**
     * Строки корзины обязаны быть массивом: невалидный тип даёт ошибку
     * валидации (400 на границе), а не TypeError до валидации.
     */
    public function testLinesMustBeArray(): void
    {
        $form = $this->form(['lines' => 'WHEY-1KG']);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('lines', $form->errors);
    }

    /**
     * Количество вне диапазона 1..999 и не-число отвергаются.
     */
    public function testQuantityBoundsAreEnforced(): void
    {
        foreach ([0, 1000, -3, 'abc', 2.5] as $badQuantity) {
            $form = $this->form(['lines' => [['sku' => 'WHEY-1KG', 'quantity' => $badQuantity]]]);

            self::assertFalse($form->validate(), 'Количество ' . var_export($badQuantity, true) . ' должно отвергаться');
        }
    }

    /**
     * Цифровая строка количества легальна: клиенты из JSON шлют и так.
     */
    public function testNumericStringQuantityIsAccepted(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => '3']],
            'delivery_type' => 'standard',
        ]);

        self::assertTrue($form->validate());
        self::assertSame(3, $form->toCommand()->lines[0]->quantity);
    }

    /**
     * Пустой артикул отвергается.
     */
    public function testBlankSkuIsRejected(): void
    {
        $form = $this->form(['lines' => [['sku' => '   ', 'quantity' => 1]]]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('lines', $form->errors);
    }

    /**
     * Пустой промокод становится null, пробелы по краям обрезаются.
     */
    public function testPromoCodeIsNormalized(): void
    {
        $blankForm = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'promo_code' => '  ',
            'delivery_type' => 'standard',
        ]);
        self::assertTrue($blankForm->validate());
        self::assertNull($blankForm->toCommand()->promoCode);

        $spacedForm = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'promo_code' => '  WINTER10  ',
            'delivery_type' => 'standard',
        ]);
        self::assertTrue($spacedForm->validate());
        self::assertSame('WINTER10', $spacedForm->toCommand()->promoCode);
    }

    /**
     * Тип доставки вне списка standard/express отвергается.
     */
    public function testUnknownDeliveryTypeIsRejected(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'delivery_type' => 'drone',
        ]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('delivery_type', $form->errors);
    }

    /**
     * Мусорный флаг зарегистрированного отвергается strict-правилом,
     * а не приводится к true: скидка не должна выдаваться по произвольной строке.
     */
    public function testRegisteredRejectsNonBoolean(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'registered' => 'maybe',
        ]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('registered', $form->errors);
    }

    /**
     * Регрессия ревью: массив/объект в promo_code даёт ошибку валидации
     * (400 на границе), а не TypeError на присваивании в load() (500).
     */
    public function testNonScalarPromoCodeIsRejectedNotTypeError(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'promo_code' => ['WINTER10'],
        ]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('promo_code', $form->errors);
    }

    /**
     * Регрессия ревью: null в delivery_type — ошибка валидации, не TypeError.
     */
    public function testNullDeliveryTypeIsRejectedNotTypeError(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'delivery_type' => null,
        ]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('delivery_type', $form->errors);
    }

    /**
     * Регрессия ревью: массив в delivery_type — ошибка валидации, не TypeError.
     */
    public function testNonScalarDeliveryTypeIsRejected(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'delivery_type' => ['standard'],
        ]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('delivery_type', $form->errors);
    }

    /**
     * Регрессия ревью: пропуск delivery_type отвергается правилом required,
     * дефолт свойства не подменяет обязательное поле молчаливым standard.
     */
    public function testOmittedDeliveryTypeIsRejected(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
        ]);

        self::assertFalse($form->validate());
        self::assertArrayHasKey('delivery_type', $form->errors);
    }

    /**
     * Регрессия ревью: скаляры неверного типа отвергаются strict-правилом in.
     * Loose-сравнение PHP даёт true == 'standard', поэтому strict обязателен.
     */
    public function testWrongScalarDeliveryTypeIsRejectedStrictly(): void
    {
        foreach ([true, 123, 1.5, 'STANDARD'] as $badValue) {
            $form = $this->form([
                'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
                'delivery_type' => $badValue,
            ]);

            self::assertFalse($form->validate(), 'Значение ' . var_export($badValue, true) . ' должно отвергаться');
            self::assertArrayHasKey('delivery_type', $form->errors);
        }
    }

    /**
     * Собирает форму из тела запроса без имени формы.
     *
     * @param array<string, mixed> $body тело запроса
     *
     * @return CalculateCartForm заполненная форма
     */
    private function form(array $body): CalculateCartForm
    {
        $form = new CalculateCartForm();
        $form->load($body, '');

        return $form;
    }
}
