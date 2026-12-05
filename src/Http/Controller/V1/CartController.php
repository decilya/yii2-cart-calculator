<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Http\Controller\V1;

use Dancecolor\Cart\Domain\Cart\CartCalculation;
use Dancecolor\Cart\Domain\Cart\CartCalculator;
use Dancecolor\Cart\Domain\Money\Percent;
use Dancecolor\Cart\Http\Form\CalculateCartForm;
use Yii;
use yii\filters\ContentNegotiator;
use yii\filters\VerbFilter;
use yii\web\Application as WebApplication;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\Request;
use yii\web\Response;

/**
 * Расчёт корзины по API первой версии.
 *
 * Контроллер тонкий: прочитать тело, отдать форме на валидацию,
 * передать команду калькулятору, представить read-модель массивом.
 * Бизнес-правил здесь нет. Калькулятор подставляется контейнером через
 * конструктор, как и часы в HealthController.
 *
 * CSRF отключён: эндпоинт не использует куки аутентификации, токен не нужен.
 * Тело запроса читается только в веб-приложении: тип приложения отсекается
 * проверкой перед обращением к компоненту запроса.
 */
final class CartController extends Controller
{
    /**
     * @var bool CSRF отключён для API-эндпоинта
     */
    public $enableCsrfValidation = false;

    /**
     * @var CartCalculator доменный сервис расчёта
     */
    private CartCalculator $calculator;

    /**
     * Собирает контроллер с внедрённым калькулятором.
     *
     * @param string $id идентификатор контроллера
     * @param \yii\base\Module $module модуль версии API
     * @param CartCalculator $calculator доменный сервис расчёта
     * @param array<string, mixed> $config конфигурация Yii
     */
    public function __construct($id, $module, CartCalculator $calculator, array $config = [])
    {
        $this->calculator = $calculator;
        parent::__construct($id, $module, $config);
    }

    /**
     * Ограничивает маршрут методом POST и фиксирует формат JSON.
     *
     * @return array<string, array<string, mixed>> конфигурация поведений
     */
    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'calculate' => ['POST'],
                ],
            ],
            'content' => [
                'class' => ContentNegotiator::class,
                'formats' => [
                    'application/json' => Response::FORMAT_JSON,
                ],
            ],
        ];
    }

    /**
     * Принимает корзину и возвращает расчёт.
     *
     * Ошибки валидации уходят как 400 bad_request через единый конверт,
     * нарушения бизнес-правил — как 422 с кодом правила.
     *
     * @return array<string, mixed> расчёт корзины для JSON-ответа
     *
     * @throws BadRequestHttpException если тело запроса не прошло валидацию
     */
    public function actionCalculate(): array
    {
        // Граница фреймворка: тело запроса берётся у приложения.
        // В домене и формах обращений к Yii::$app нет. Проверки типа
        // сужают union из описаний Yii: консоль и null не должны попасть
        // в расчёт даже при ошибочном вызове.
        $app = Yii::$app;
        if (!$app instanceof WebApplication) {
            throw new BadRequestHttpException('Ожидается веб-приложение.');
        }

        $request = $app->getRequest();
        if (!$request instanceof Request) {
            throw new BadRequestHttpException('Ожидается веб-запрос.');
        }

        $bodyParams = $request->getBodyParams();
        if (!is_array($bodyParams)) {
            throw new BadRequestHttpException('Тело запроса должно быть JSON-объектом.');
        }

        $form = new CalculateCartForm();
        $form->load($bodyParams, '');

        if (!$form->validate()) {
            $firstErrors = $form->getFirstErrors();

            throw new BadRequestHttpException(reset($firstErrors) ?: 'Некорректное тело запроса.');
        }

        return $this->presentCalculation($this->calculator->calculate($form->toCommand()));
    }

    /**
     * Представляет read-модель расчёта массивом для JSON-ответа.
     *
     * Деньги отдаются строками с двумя знаками: формат ответа не должен
     * терять точность во float на стороне клиента.
     *
     * @param CartCalculation $calculation посчитанная корзина
     *
     * @return array<string, mixed> структура ответа API
     */
    private function presentCalculation(CartCalculation $calculation): array
    {
        $presentedLines = [];
        foreach ($calculation->lines as $line) {
            $presentedLines[] = [
                'sku' => $line->sku->value,
                'title' => $line->title,
                'unit_price' => $line->unitPrice->toRublesString(),
                'quantity' => $line->quantity,
                'base' => $line->base->toRublesString(),
                'discount_percent' => $this->presentPercent($line->discountPercent),
                'discount' => $line->discount->toRublesString(),
                'total' => $line->total->toRublesString(),
                'is_gift' => $line->isGift,
            ];
        }

        $presentedPayments = [];
        foreach ($calculation->payments as $payment) {
            $presentedPayments[] = [
                'legal_entity_id' => $payment->legalEntityId->value,
                'amount' => $payment->amount->toRublesString(),
            ];
        }

        return [
            'lines' => $presentedLines,
            'goods_total' => $calculation->goodsTotal->toRublesString(),
            'discount_total' => $calculation->discountTotal->toRublesString(),
            'delivery_price' => $calculation->deliveryPrice->toRublesString(),
            'gift_included' => $calculation->giftIncluded,
            'grand_total' => $calculation->grandTotal->toRublesString(),
            'payments' => $presentedPayments,
        ];
    }

    /**
     * Процент для ответа: нормализованное значение без хвостовых нулей.
     *
     * Нули убираются строкой, а не масштабом: "25.000000" становится "25",
     * "7.500000" — "7.5", точность не теряется и усечения нет.
     *
     * @param Percent $percent применённый процент
     *
     * @return string процент для ответа API
     */
    private function presentPercent(Percent $percent): string
    {
        return rtrim(rtrim($percent->value, '0'), '.');
    }
}
