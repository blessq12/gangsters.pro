<?php

namespace App\Infrastructure\Order\Adapter;

use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Menu\Entity\BranchMenuItem;
use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use App\Domain\Supporting\Menu\Repository\BranchMenuRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;

/**
 * ACL: Order читает меню через Menu projection + Catalog reference.
 * Состав сета и теги товара — Catalog; price/availability — Menu.
 */
final class EloquentOrderBranchMenuSnapshotPort implements OrderBranchMenuSnapshotPort
{
    public function __construct(
        private readonly BranchMenuRepository $menu,
        private readonly SetRepository $sets,
        private readonly BranchSetOfferRepository $setOffers,
        private readonly CatalogItemRepository $catalog,
        private readonly ProductTagRepository $productTags,
    ) {}

    public function listAvailableByBranch(int $branchId): array
    {
        $items = [];
        foreach ($this->menu->listAvailableByBranch($branchId) as $item) {
            $items[] = $this->menuItemSnapshot($item);
        }

        return $items;
    }

    public function findByBranchAndItemIds(int $branchId, array $catalogItemIds): array
    {
        $indexed = [];
        foreach ($this->menu->findByBranchAndItemIds($branchId, $catalogItemIds) as $catalogItemId => $item) {
            $indexed[(int) $catalogItemId] = $this->menuItemSnapshot($item);
        }

        return $indexed;
    }

    public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?array
    {
        $item = $this->menu->findOffer($branchId, $catalogItemId, $sizeCode);

        return $item instanceof BranchMenuItem ? $this->menuItemSnapshot($item) : null;
    }

    public function findAvailableSetsByBranchAndIds(int $branchId, array $ids): array
    {
        $offers = $this->indexOffers($this->setOffers->findByBranchAndSetIds($branchId, $ids));
        $sets = $this->indexSets($this->sets->findByIds($ids));

        $indexed = [];
        foreach ($ids as $rawId) {
            $setId = (int) $rawId;
            $set = $sets[$setId] ?? null;
            $offer = $offers[$setId] ?? null;
            if (! $set instanceof Set || ! $offer instanceof BranchSetOffer) {
                continue;
            }
            if (! $offer->isAvailable() || ! $set->isActive() || $set->lines() === []) {
                continue;
            }
            $indexed[$setId] = $this->setSnapshot($set, $offer);
        }

        return $indexed;
    }

    public function listAvailableSetsByBranch(int $branchId): array
    {
        $offers = $this->setOffers->listAvailableByBranch($branchId);
        if ($offers === []) {
            return [];
        }

        $setIds = array_map(static fn (BranchSetOffer $offer): int => $offer->setId(), $offers);
        $sets = $this->indexSets($this->sets->findByIds($setIds));
        $offerBySet = $this->indexOffers($offers);

        $indexed = [];
        foreach ($setIds as $setId) {
            $set = $sets[$setId] ?? null;
            $offer = $offerBySet[$setId] ?? null;
            if (! $set instanceof Set || ! $offer instanceof BranchSetOffer) {
                continue;
            }
            if (! $set->isActive() || $set->lines() === []) {
                continue;
            }
            $indexed[$setId] = $this->setSnapshot($set, $offer);
        }

        return $indexed;
    }

    public function listProductIdsByTagCode(string $tagCode): array
    {
        return $this->productTags->listProductIdsByTagCode($tagCode);
    }

    public function findActiveProductsByIds(array $ids): array
    {
        $products = $this->catalog->findActiveProductsByIds($ids);
        $tagsByProductId = $this->productTags->findTagCodesByProductIds(
            array_map(static fn (Product $product): int => $product->id(), $products),
        );

        $indexed = [];
        foreach ($products as $product) {
            $images = [];
            foreach ($product->images() as $image) {
                $images[] = $image->path();
            }

            $sizeGrid = [];
            foreach ($product->sizeGrid() as $size) {
                $sizeGrid[] = [
                    'code' => $size->code(),
                    'label' => $size->label(),
                    'unit' => $size->unit()->value,
                    'amount' => $size->amount(),
                    'sort_order' => $size->sortOrder(),
                    'is_active' => $size->isActive(),
                ];
            }

            $indexed[$product->id()] = [
                'id' => $product->id(),
                'name' => $product->name(),
                'sku' => $product->sku(),
                'tags' => $tagsByProductId[$product->id()] ?? [],
                'images' => $images,
                'size_grid' => $sizeGrid,
            ];
        }

        return $indexed;
    }

    public function findProductNamesByIds(array $ids): array
    {
        return $this->catalog->findProductNamesByIds($ids);
    }

    /**
     * @return array{catalog_item_id: int, is_available: bool, price_kopecks: int, size_code: string|null}
     */
    private function menuItemSnapshot(BranchMenuItem $item): array
    {
        return [
            'catalog_item_id' => $item->catalogItemId(),
            'is_available' => $item->isAvailable(),
            'price_kopecks' => $item->priceKopecks(),
            'size_code' => $item->sizeCode(),
        ];
    }

    /**
     * @return array{id: int, name: string, is_available: bool, price_kopecks: int, composition: list<array{product_id: int, quantity: int, size_code: string|null}>}
     */
    private function setSnapshot(Set $set, BranchSetOffer $offer): array
    {
        $composition = [];
        foreach ($set->lines() as $line) {
            $composition[] = [
                'product_id' => $line->productId(),
                'quantity' => $line->quantity(),
                'size_code' => $line->sizeCode(),
            ];
        }

        return [
            'id' => $set->id(),
            'name' => $set->name(),
            'is_available' => $offer->isAvailable(),
            'price_kopecks' => $offer->priceKopecks(),
            'composition' => $composition,
        ];
    }

    /**
     * @param  list<BranchSetOffer>  $offers
     * @return array<int, BranchSetOffer>
     */
    private function indexOffers(array $offers): array
    {
        $indexed = [];
        foreach ($offers as $offer) {
            $indexed[$offer->setId()] = $offer;
        }

        return $indexed;
    }

    /**
     * @param  list<Set>  $sets
     * @return array<int, Set>
     */
    private function indexSets(array $sets): array
    {
        $indexed = [];
        foreach ($sets as $set) {
            $indexed[$set->id()] = $set;
        }

        return $indexed;
    }
}
