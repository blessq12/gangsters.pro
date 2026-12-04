<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Infrastructure\Catalog\Model\TagModel;

final class TagMapper
{
    public function toDomain(TagModel $row): Tag
    {
        return Tag::restore(
            id: (int) $row->id,
            code: (string) $row->code,
            label: (string) $row->label,
            color: (string) $row->color,
            isActive: (bool) $row->is_active,
            sortOrder: (int) $row->sort_order,
        );
    }

    /**
     * @return array{
     *   code: string,
     *   label: string,
     *   color: string,
     *   is_active: bool,
     *   sort_order: int
     * }
     */
    public function toPersistence(Tag $tag): array
    {
        return [
            'code' => $tag->code(),
            'label' => $tag->label(),
            'color' => $tag->color(),
            'is_active' => $tag->isActive(),
            'sort_order' => $tag->sortOrder(),
        ];
    }
}
