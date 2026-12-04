<?php

namespace App\Application\Menu\Presenter;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Menu\Entity\BranchCategoryEntry;
use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;

/**
 * Формат ответа категорий/тегов/наборов для админки (Catalog + Menu projection).
 * branch_id в payload — контекст витрины, не владение справочником.
 */
final class BranchMenuStructurePresenter
{
    /**
     * @param  list<BranchCategoryEntry>  $entries
     * @return array<string, mixed>
     */
    public function category(
        Category $category,
        BranchCategoryPlacement $placement,
        array $entries,
    ): array {
        return [
            'id' => $category->id(),
            'branch_id' => $placement->branchId(),
            'name' => $category->name(),
            'slug' => $category->slug(),
            'sort_order' => $placement->sortOrder(),
            'is_active' => $placement->isIncluded(),
            'items' => array_map(
                static fn (BranchCategoryEntry $entry): array => [
                    'entry_kind' => $entry->entryKind()->value,
                    'entry_id' => $entry->entryId(),
                    'sort_order' => $entry->sortOrder(),
                ],
                $entries,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function tag(Tag $tag, int $branchId): array
    {
        return [
            'id' => $tag->id(),
            'branch_id' => $branchId,
            'code' => $tag->code(),
            'label' => $tag->label(),
            'color' => $tag->color(),
            'is_active' => $tag->isActive(),
            'sort_order' => $tag->sortOrder(),
        ];
    }

    /**
     * @param  list<int>  $tagIds
     * @return array<string, mixed>
     */
    public function set(Set $set, BranchSetOffer $offer, array $tagIds = []): array
    {
        return [
            'id' => $set->id(),
            'branch_id' => $offer->branchId(),
            'name' => $set->name(),
            'slug' => $set->slug(),
            'description' => $set->description(),
            'is_available' => $offer->isAvailable(),
            'price_kopecks' => $offer->priceKopecks(),
            'price_rubles' => intdiv($offer->priceKopecks(), 100),
            'status' => $set->status()->value,
            'lines' => array_map(
                static fn (SetLine $line): array => [
                    'catalog_item_id' => $line->productId(),
                    'quantity' => $line->quantity(),
                    'size_code' => $line->sizeCode(),
                ],
                $set->lines(),
            ),
            'tag_ids' => $tagIds,
        ];
    }
}
