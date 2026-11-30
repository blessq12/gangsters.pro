<?php

namespace App\Infrastructure\Order\Adapter;

use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Menu\Entity\BranchSet;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Repository\BranchCategoryRepository;
use App\Domain\Supporting\Menu\Repository\BranchMenuRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetRepository;

/**
 * ACL: Order читает меню/сеты/продукты через Menu+Catalog репозитории в Infrastructure.
 */
final class EloquentOrderBranchMenuSnapshotPort implements OrderBranchMenuSnapshotPort
{
    public function __construct(
        private readonly BranchMenuRepository $menu,
        private readonly BranchSetRepository $branchSets,
        private readonly BranchCategoryRepository $categories,
        private readonly CatalogItemRepository $catalog,
    ) {}

    public function listAvailableByBranch(int $branchId): array
    {
        $items = [];
        foreach ($this->menu->listAvailableByBranch($branchId) as $item) {
            $items[] = [
                'catalog_item_id' => $item->catalogItemId(),
                'is_available' => $item->isAvailable(),
                'price_kopecks' => $item->priceKopecks(),
            ];
        }

        return $items;
    }

    public function findByBranchAndItemIds(int $branchId, array $catalogItemIds): array
    {
        $indexed = [];
        foreach ($this->menu->findByBranchAndItemIds($branchId, $catalogItemIds) as $catalogItemId => $item) {
            $indexed[(int) $catalogItemId] = [
                'catalog_item_id' => $item->catalogItemId(),
                'is_available' => $item->isAvailable(),
                'price_kopecks' => $item->priceKopecks(),
            ];
        }

        return $indexed;
    }

    public function findAvailableSetsByBranchAndIds(int $branchId, array $ids): array
    {
        $indexed = [];
        foreach ($this->branchSets->findAvailableByBranchAndIds($branchId, $ids) as $set) {
            $indexed[$set->id()] = $this->setSnapshot($set);
        }

        return $indexed;
    }

    public function listAvailableSetsByBranch(int $branchId): array
    {
        $indexed = [];
        foreach ($this->branchSets->listByBranch($branchId) as $set) {
            if (! $set->isAvailable() || $set->lines() === []) {
                continue;
            }
            $indexed[$set->id()] = $this->setSnapshot($set);
        }

        return $indexed;
    }

    public function listProductIdsByRole(int $branchId, string $role): array
    {
        $category = null;
        foreach ($this->categories->listActiveOrderedByBranch($branchId) as $row) {
            if ($role === 'complement' && $row->isComplement()) {
                $category = $row;
                break;
            }
            if ($role === 'gift' && $row->isGift()) {
                $category = $row;
                break;
            }
        }
        if ($category === null) {
            return [];
        }

        $ids = [];
        foreach ($this->categories->findItemsByCategoryId($category->id()) as $item) {
            if ($item->entryKind() !== BranchMenuEntryKind::Product) {
                continue;
            }
            $ids[] = $item->entryId();
        }

        return array_values(array_unique($ids));
    }

    public function findActiveProductsByIds(array $ids): array
    {
        $indexed = [];
        foreach ($this->catalog->findActiveProductsByIds($ids) as $product) {
            $images = [];
            foreach ($product->images() as $image) {
                $images[] = $image->path();
            }

            $indexed[$product->id()] = [
                'id' => $product->id(),
                'name' => $product->name(),
                'sku' => $product->sku(),
                'is_roll' => $product->isRoll(),
                'images' => $images,
            ];
        }

        return $indexed;
    }

    public function findProductNamesByIds(array $ids): array
    {
        return $this->catalog->findProductNamesByIds($ids);
    }

    /**
     * @return array{id: int, name: string, is_available: bool, price_kopecks: int, composition: list<array{product_id: int, quantity: int}>}
     */
    private function setSnapshot(BranchSet $set): array
    {
        $composition = [];
        foreach ($set->lines() as $line) {
            $composition[] = [
                'product_id' => $line->catalogItemId(),
                'quantity' => $line->quantity(),
            ];
        }

        return [
            'id' => $set->id(),
            'name' => $set->name(),
            'is_available' => $set->isAvailable(),
            'price_kopecks' => $set->priceKopecks(),
            'composition' => $composition,
        ];
    }
}
