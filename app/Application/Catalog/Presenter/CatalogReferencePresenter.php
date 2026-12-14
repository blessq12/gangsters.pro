<?php

namespace App\Application\Catalog\Presenter;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;

final class CatalogReferencePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function category(Category $category): array
    {
        return [
            'id' => $category->id(),
            'name' => $category->name(),
            'sort_order' => $category->sortOrder(),
            'is_active' => $category->isActive(),
            'is_on_vitrine' => $category->isOnVitrine(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function set(Set $set): array
    {
        return [
            'id' => $set->id(),
            'name' => $set->name(),
            'description' => $set->description(),
            'status' => $set->status()->value,
            'is_on_vitrine' => $set->isOnVitrine(),
            'lines' => array_map(
                static fn (SetLine $line): array => [
                    'catalog_item_id' => $line->productId(),
                    'quantity' => $line->quantity(),
                    'size_code' => $line->sizeCode(),
                ],
                $set->lines(),
            ),
        ];
    }
}
