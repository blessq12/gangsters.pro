<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Infrastructure\Catalog\Model\CategoryModel;

final class CategoryMapper
{
    public function toDomain(CategoryModel $row): Category
    {
        return Category::restore(
            id: (int) $row->id,
            name: (string) $row->name,
            sortOrder: (int) $row->sort_order,
            isOnVitrine: (bool) ($row->is_on_vitrine ?? false),
        );
    }

    /**
     * @return array{
     *   name: string,
     *   is_on_vitrine: bool,
     *   sort_order: int
     * }
     */
    public function toPersistence(Category $category): array
    {
        return [
            'name' => $category->name(),
            'is_on_vitrine' => $category->isOnVitrine(),
            'sort_order' => $category->sortOrder(),
        ];
    }
}
