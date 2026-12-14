<?php

namespace App\Application\Catalog\Presenter;

use App\Domain\Supporting\Catalog\Entity\FilterTag;

final class FilterTagPresenter
{
    /**
     * @return array{id: int, name: string, sort_order: int}
     */
    public function tag(FilterTag $tag): array
    {
        return [
            'id' => $tag->id(),
            'name' => $tag->name(),
            'sort_order' => $tag->sortOrder(),
        ];
    }

    /**
     * @return array{id: int, name: string, sort_order: int}
     */
    public function publicTag(FilterTag $tag): array
    {
        return $this->tag($tag);
    }
}
