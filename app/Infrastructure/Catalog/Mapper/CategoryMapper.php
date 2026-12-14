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
            slug: (string) $row->slug,
            isActive: (bool) $row->is_active,
            sortOrder: (int) $row->sort_order,
            isOnVitrine: (bool) ($row->is_on_vitrine ?? false),
        );
    }

    /**
     * @return array{
     *   name: string,
     *   slug: string,
     *   is_active: bool,
     *   is_on_vitrine: bool,
     *   sort_order: int
     * }
     */
    public function toPersistence(Category $category): array
    {
        return [
            'name' => $category->name(),
            'slug' => $category->slug(),
            'is_active' => $category->isActive(),
            'is_on_vitrine' => $category->isOnVitrine(),
            'sort_order' => $category->sortOrder(),
        ];
    }
}
