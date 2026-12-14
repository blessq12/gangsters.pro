<?php

namespace App\Infrastructure\Order\Adapter;

use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\SetPrice;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;

/**
 * ACL: Order читает цены/сеты из Catalog (branch_id в сигнатуре — legacy guard, не join menu).
 */
final class EloquentOrderBranchMenuSnapshotPort implements OrderBranchMenuSnapshotPort
{
    public function __construct(
        private readonly ItemPriceRepository $itemPrices,
        private readonly SetRepository $sets,
        private readonly SetPriceRepository $setPrices,
        private readonly CatalogItemRepository $catalog,
        private readonly ProductTagRepository $productTags,
    ) {}

    public function listAvailableByBranch(int $branchId): array
    {
        unset($branchId);
        $items = [];
        foreach ($this->itemPrices->listAvailable() as $item) {
            $items[] = $this->itemPriceSnapshot($item);
        }

        return $items;
    }

    public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?array
    {
        unset($branchId);
        $item = $this->itemPrices->findOffer($catalogItemId, $sizeCode);

        return $item instanceof ItemPrice ? $this->itemPriceSnapshot($item) : null;
    }

    public function findAvailableSetsByBranchAndIds(int $branchId, array $ids): array
    {
        unset($branchId);
        $offers = $this->setPrices->findBySetIds($ids);
        $sets = $this->indexSets($this->sets->findByIds($ids));

        $indexed = [];
        foreach ($ids as $rawId) {
            $setId = (int) $rawId;
            $set = $sets[$setId] ?? null;
            $offer = $offers[$setId] ?? null;
            if (! $set instanceof Set || ! $offer instanceof SetPrice) {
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
        unset($branchId);
        $offers = $this->setPrices->listAvailable();
        if ($offers === []) {
            return [];
        }

        $setIds = array_map(static fn (SetPrice $offer): int => $offer->setId(), $offers);
        $sets = $this->indexSets($this->sets->findByIds($setIds));
        $offerBySet = $this->indexOffers($offers);

        $indexed = [];
        foreach ($setIds as $setId) {
            $set = $sets[$setId] ?? null;
            $offer = $offerBySet[$setId] ?? null;
            if (! $set instanceof Set || ! $offer instanceof SetPrice) {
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
    private function itemPriceSnapshot(ItemPrice $item): array
    {
        return [
            'catalog_item_id' => $item->productId(),
            'is_available' => $item->isAvailable(),
            'price_kopecks' => $item->priceKopecks(),
            'size_code' => $item->sizeCode(),
        ];
    }

    /**
     * @return array{id: int, name: string, is_available: bool, price_kopecks: int, composition: list<array{product_id: int, quantity: int, size_code: string|null}>}
     */
    private function setSnapshot(Set $set, SetPrice $offer): array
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
     * @param  list<SetPrice>  $offers
     * @return array<int, SetPrice>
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
