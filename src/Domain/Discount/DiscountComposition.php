<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Discount;

use Dancecolor\Cart\Domain\Money\Percent;

/**
 * Композиция скидок одной строки корзины.
 *
 * Правило магазина: скидка зарегистрированного, максимум категорийная
 * и промокод складываются аддитивно с потолком 100. Потолок применяет
 * Percent::addCapped, здесь только порядок сложения и трактовка отсутствия.
 *
 * Отсутствие категорийной акции или промокода приходит как семантический
 * null и превращается в нулевой процент ровно здесь: ноль — нейтраль
 * сложения, а не затычка отсутствующих данных. Выше по стеку null не течёт.
 *
 * Сервис stateless и без зависимостей: правило одно, подмена не планируется,
 * поэтому интерфейс не заводим. Зависимости не нужны — все проценты
 * приходят параметрами, что держит политику чистой и тестируемой без Yii.
 */
final class DiscountComposition
{
    /**
     * Собирает итоговый процент скидки строки.
     *
     * @param Percent $registered скидка зарегистрированного покупателя
     * @param ?Percent $category максимум категорийных акций, null если акций нет
     * @param ?Percent $promo процент промокода, null если промокод не применён
     *
     * @return Percent итоговый процент, не превышающий 100
     */
    public function compose(Percent $registered, ?Percent $category, ?Percent $promo): Percent
    {
        return $registered
            ->addCapped($category ?? Percent::zero())
            ->addCapped($promo ?? Percent::zero());
    }
}
