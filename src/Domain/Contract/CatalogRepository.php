<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Contract;

use Dancecolor\Cart\Domain\Catalog\CatalogItem;
use Dancecolor\Cart\Domain\Catalog\Category;
use Dancecolor\Cart\Domain\Catalog\CategoryId;
use Dancecolor\Cart\Domain\Catalog\Sku;

/**
 * Репозиторий каталога товаров.
 *
 * Интерфейс для доступа к данным каталога. Доменный слой не знает,
 * откуда берутся товары - из JSON, MySQL или внешнего API.
 * Конкретная реализация живёт в инфраструктуре.
 */
interface CatalogRepository
{
    /**
     * Ищет товар по артикулу.
     *
     * Возвращает null, если товар с таким артикулом не найден.
     * Это нормальная ситуация - клиент мог запросить несуществующий товар,
     * и ошибка бросается только при попытке добавить его в корзину.
     *
     * @param Sku $sku артикул товара
     *
     * @return ?CatalogItem товар или null, если не найден
     */
    public function findBySku(Sku $sku): ?CatalogItem;

    /**
     * Возвращает все категории каталога.
     *
     * Категории используются для применения акций. Репозиторий возвращает
     * плоский список, дерево строится в доменном сервисе по parentId.
     *
     * @return Category[] список категорий
     */
    public function findAllCategories(): array;


    /**
     * Ищет категорию по идентификатору.
     *
     * Возвращает null, если категория не найдена.
     *
     * @param CategoryId $id идентификатор категории
     *
     * @return ?Category категория или null, если не найдена
     */
    public function findCategoryById(CategoryId $id): ?Category;

    /**
     * Возвращает все акции категорий каталога.
     *
     * Акции нужны политике скидок для выбора применимой. Репозиторий
     * отдаёт плоский список, привязку к дереву категорий делает домен.
     *
     * @return \Dancecolor\Cart\Domain\Discount\CategoryPromotion[] список акций
     */
    public function findAllPromotions(): array;
}
