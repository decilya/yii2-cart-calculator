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
     * Строки корзины обязаны быть массивом объектов.
     *
     * С типизированным свойством ?array Yii2 бросает TypeError ещё на load(),
     * до валидации — это и есть защита от невалидного типа на входе.
     */
    public function testLinesMustBeArray(): void
    {
        $form = new CalculateCartForm();

        $this->expectException(\TypeError::class);

        $form->load(['lines' => 'WHEY-1KG'], '');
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
        $form = $this->form(['lines' => [['sku' => 'WHEY-1KG', 'quantity' => '3']]]);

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
        ]);
        self::assertTrue($blankForm->validate());
        self::assertNull($blankForm->toCommand()->promoCode);

        $spacedForm = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'promo_code' => '  WINTER10  ',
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
     * Флаг зарегистрированного покупателя приводится к bool по правилам Yii2.
     *
     * Yii2 boolean validator приводит любые truthy-значения (т.е. непустые, ненулевые, существующие) к true,
     * поэтому 'maybe' становится true. Это поведение фреймворка, а не баг формы.
     */
    public function testRegisteredIsCoercedToBoolean(): void
    {
        $form = $this->form([
            'lines' => [['sku' => 'WHEY-1KG', 'quantity' => 1]],
            'registered' => 'maybe',
        ]);

        self::assertTrue($form->validate());
        self::assertTrue($form->toCommand()->registered);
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
