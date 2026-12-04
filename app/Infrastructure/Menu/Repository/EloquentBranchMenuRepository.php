<?php

namespace App\Infrastructure\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchMenuItem;
use App\Domain\Supporting\Menu\Repository\BranchMenuRepository;
use App\Infrastructure\Menu\Mapper\BranchMenuMapper;
use App\Infrastructure\Menu\Model\BranchMenuItemModel;
use Illuminate\Support\Facades\DB;

final class EloquentBranchMenuRepository implements BranchMenuRepository
{
    public function __construct(
        private readonly BranchMenuMapper $mapper,
    ) {}

    public function listByBranch(int $branchId): array
    {
        return BranchMenuItemModel::query()
            ->where('branch_id', $branchId)
            ->orderBy('catalog_item_id')
            ->orderBy('size_code')
            ->get()
            ->map(fn (BranchMenuItemModel $row) => $this->mapper->toDomain($row))
            ->all();
    }

    public function listAvailableByBranch(int $branchId): array
    {
        return BranchMenuItemModel::query()
            ->where('branch_id', $branchId)
            ->where('is_available', true)
            ->orderBy('catalog_item_id')
            ->orderBy('size_code')
            ->get()
            ->map(fn (BranchMenuItemModel $row) => $this->mapper->toDomain($row))
            ->all();
    }

    public function findByBranchAndItemIds(int $branchId, array $catalogItemIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $catalogItemIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            return [];
        }

        $out = [];
        $rows = BranchMenuItemModel::query()
            ->where('branch_id', $branchId)
            ->whereIn('catalog_item_id', $ids)
            ->whereNull('size_code')
            ->get();
        foreach ($rows as $row) {
            $item = $this->mapper->toDomain($row);
            $out[$item->catalogItemId()] = $item;
        }

        return $out;
    }

    public function listByBranchAndProduct(int $branchId, int $catalogItemId): array
    {
        return BranchMenuItemModel::query()
            ->where('branch_id', $branchId)
            ->where('catalog_item_id', $catalogItemId)
            ->orderBy('size_code')
            ->get()
            ->map(fn (BranchMenuItemModel $row) => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?BranchMenuItem
    {
        $query = BranchMenuItemModel::query()
            ->where('branch_id', $branchId)
            ->where('catalog_item_id', $catalogItemId);

        $normalized = $sizeCode !== null ? trim($sizeCode) : null;
        if ($normalized === null || $normalized === '') {
            $query->whereNull('size_code');
        } else {
            $query->where('size_code', $normalized);
        }

        $row = $query->first();

        return $row instanceof BranchMenuItemModel ? $this->mapper->toDomain($row) : null;
    }

    public function upsert(BranchMenuItem $item): BranchMenuItem
    {
        $row = BranchMenuItemModel::query()->updateOrCreate(
            [
                'branch_id' => $item->branchId(),
                'catalog_item_id' => $item->catalogItemId(),
                'size_code' => $item->sizeCode(),
            ],
            [
                'is_available' => $item->isAvailable(),
                'price_kopecks' => $item->priceKopecks(),
            ],
        );

        return $this->mapper->toDomain($row);
    }

    public function upsertMany(int $branchId, array $items): void
    {
        DB::transaction(function () use ($branchId, $items): void {
            foreach ($items as $item) {
                if (! $item instanceof BranchMenuItem) {
                    continue;
                }
                if ($item->branchId() !== $branchId) {
                    throw new \InvalidArgumentException('branch_id позиции меню не совпадает.');
                }
                $this->upsert($item);
            }
        });
    }

    public function delete(int $branchId, int $catalogItemId, ?string $sizeCode = null): void
    {
        $query = BranchMenuItemModel::query()
            ->where('branch_id', $branchId)
            ->where('catalog_item_id', $catalogItemId);

        if ($sizeCode !== null) {
            $normalized = trim($sizeCode);
            if ($normalized === '') {
                $query->whereNull('size_code');
            } else {
                $query->where('size_code', $normalized);
            }
        }

        $query->delete();
    }
}
