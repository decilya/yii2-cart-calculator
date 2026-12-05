<?php

declare(strict_types=1);

namespace Dancecolor\Cart\Domain\Catalog;

/**
 * Категория каталога как Value Object.
 *
 * Категория - узел дерева: у неё есть идентификатор, опциональный
 * родитель и флаг скрытости. Акции применяются к категории и
 * наследуются вниз по дереву, поэтому parentId участвует в обходе
 * при поиске применимой акции для товара.
 *
 * parentId - единственный оправданный null в домене: корневая
 * категория не имеет родителя, и подставлять фиктивный идентификатор
 * было бы искажением данных. Тип ?CategoryId явно это выражает.
 *
 * Скрытая категория (hidden = true) не даёт свою акцию товарам,
 * но сам товар из продажи не исчезает: это правило зафиксировано
 * в таблице решений README.
 *
 * Все поля открыты как public readonly, геттеры-прокладки не заведены.
 */
final readonly class Category
{
    /**
     * @param CategoryId $id идентификатор категории
     * @param ?CategoryId $parentId идентификатор родителя, null для корневой
     * @param bool $hidden признак скрытой категории
     */
    public function __construct(
        public CategoryId $id,
        public ?CategoryId $parentId = null,
        public bool $hidden = false
    ) {
    }
}
