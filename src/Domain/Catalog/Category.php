<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Catalog;

/**
 * Категория каталога как Value Object.
 *
 * Узел дерева: идентификатор, опциональный родитель и флаг скрытости.
 * Акции наследуются вниз по дереву, поэтому parentId участвует в обходе.
 *
 * parentId — семантический null: корневая категория не имеет родителя,
 * фиктивный идентификатор был бы искажением данных. Скрытая категория
 * не даёт свою акцию товарам, но товар из продажи не исчезает.
 *
 * Свойства объявлены сверху, присваивание в теле конструктора.
 */
final readonly class Category
{
    /**
     * @var CategoryId идентификатор категории
     */
    public CategoryId $id;

    /**
     * @var ?CategoryId идентификатор родителя, null для корневой
     */
    public ?CategoryId $parentId;

    /**
     * @var bool признак скрытой категории
     */
    public bool $hidden;

    /**
     * Собирает категорию из проверенных значений.
     *
     * @param CategoryId $id идентификатор категории
     * @param ?CategoryId $parentId идентификатор родителя, null для корня
     * @param bool $hidden признак скрытой категории
     */
    public function __construct(CategoryId $id, ?CategoryId $parentId = null, bool $hidden = false)
    {
        $this->id = $id;
        $this->parentId = $parentId;
        $this->hidden = $hidden;
    }
}
