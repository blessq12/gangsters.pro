<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\FilterTag;
use App\Infrastructure\Catalog\Model\FilterTagModel;

final class FilterTagMapper
{
    public function toDomain(FilterTagModel $row): FilterTag
    {
        return FilterTag::restore(
            id: (int) $row->id,
            name: (string) $row->name,
            isActive: (bool) $row->is_active,
            sortOrder: (int) $row->sort_order,
        );
    }

    /**
     * @return array{name: string, is_active: bool, sort_order: int}
     */
    public function toPersistence(FilterTag $tag): array
    {
        return [
            'name' => $tag->name(),
            'is_active' => $tag->isActive(),
            'sort_order' => $tag->sortOrder(),
        ];
    }
}
