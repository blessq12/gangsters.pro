<?php

namespace App\Infrastructure\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;
use App\Infrastructure\Menu\Model\BranchCategoryPlacementModel;
use Illuminate\Support\Facades\DB;

final class EloquentBranchCategoryPlacementRepository implements BranchCategoryPlacementRepository
{
    public function find(int $branchId, int $categoryId): ?BranchCategoryPlacement
    {
        $row = BranchCategoryPlacementModel::query()
            ->where('branch_id', $branchId)
            ->where('category_id', $categoryId)
            ->first();

        return $row instanceof BranchCategoryPlacementModel ? $this->toDomain($row) : null;
    }

    public function listByBranch(int $branchId): array
    {
        return BranchCategoryPlacementModel::query()
            ->where('branch_id', $branchId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (BranchCategoryPlacementModel $row): BranchCategoryPlacement => $this->toDomain($row))
            ->values()
            ->all();
    }

    public function listIncludedByBranch(int $branchId): array
    {
        return BranchCategoryPlacementModel::query()
            ->where('branch_id', $branchId)
            ->where('is_included', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (BranchCategoryPlacementModel $row): BranchCategoryPlacement => $this->toDomain($row))
            ->values()
            ->all();
    }

    public function save(BranchCategoryPlacement $placement): void
    {
        BranchCategoryPlacementModel::query()->updateOrCreate(
            [
                'branch_id' => $placement->branchId(),
                'category_id' => $placement->categoryId(),
            ],
            [
                'sort_order' => $placement->sortOrder(),
                'is_included' => $placement->isIncluded(),
            ],
        );
    }

    public function replaceForBranch(int $branchId, array $placements): void
    {
        DB::transaction(function () use ($branchId, $placements): void {
            BranchCategoryPlacementModel::query()->where('branch_id', $branchId)->delete();

            foreach ($placements as $placement) {
                if (! $placement instanceof BranchCategoryPlacement) {
                    continue;
                }
                if ($placement->branchId() !== $branchId) {
                    throw new \InvalidArgumentException('placement.branch_id не совпадает с филиалом.');
                }
                $this->save($placement);
            }
        });
    }

    public function delete(int $branchId, int $categoryId): void
    {
        BranchCategoryPlacementModel::query()
            ->where('branch_id', $branchId)
            ->where('category_id', $categoryId)
            ->delete();
    }

    private function toDomain(BranchCategoryPlacementModel $row): BranchCategoryPlacement
    {
        return new BranchCategoryPlacement(
            branchId: (int) $row->branch_id,
            categoryId: (int) $row->category_id,
            sortOrder: (int) $row->sort_order,
            isIncluded: (bool) $row->is_included,
            id: (int) $row->id,
        );
    }
}
