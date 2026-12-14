<?php

namespace App\Application\Catalog\Presenter;

use App\Domain\Supporting\Catalog\Entity\FilterTag;

final class FilterTagPresenter
{
    /**
     * @return array{id: int, name: string, sort_order: int, is_active: bool}
     */
    public function tag(FilterTag $tag): array
    {
        return [
            'id' => $tag->id(),
            'name' => $tag->name(),
            'sort_order' => $tag->sortOrder(),
            'is_active' => $tag->isActive(),
        ];
    }

    /**
     * Public chip payload (без is_active — в ответ попадают только активные).
     *
     * @return array{id: int, name: string, sort_order: int}
     */
    public function publicTag(FilterTag $tag): array
    {
        return [
            'id' => $tag->id(),
            'name' => $tag->name(),
            'sort_order' => $tag->sortOrder(),
        ];
    }
}
