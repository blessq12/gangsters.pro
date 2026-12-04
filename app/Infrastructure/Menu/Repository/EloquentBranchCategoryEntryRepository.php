<?php

namespace App\Infrastructure\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchCategoryEntry;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Infrastructure\Menu\Model\BranchCategoryEntryModel;
use Illuminate\Support\Facades\DB;

final class EloquentBranchCategoryEntryRepository implements BranchCategoryEntryRepository
{
    public function listByBranch(int $branchId): array
    {
        return BranchCategoryEntryModel::query()
            ->where('branch_id', $branchId)
            ->orderBy('category_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (BranchCategoryEntryModel $row): BranchCategoryEntry => $this->toDomain($row))
            ->values()
            ->all();
    }

    public function listByBranchAndCategory(int $branchId, int $categoryId): array
    {
        return BranchCategoryEntryModel::query()
            ->where('branch_id', $branchId)
            ->where('category_id', $categoryId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (BranchCategoryEntryModel $row): BranchCategoryEntry => $this->toDomain($row))
            ->values()
            ->all();
    }

    public function replaceForBranchCategory(int $branchId, int $categoryId, array $entries): void
    {
        DB::transaction(function () use ($branchId, $categoryId, $entries): void {
            BranchCategoryEntryModel::query()
                ->where('branch_id', $branchId)
                ->where('category_id', $categoryId)
                ->delete();

            foreach ($entries as $entry) {
                if (! $entry instanceof BranchCategoryEntry) {
                    continue;
                }
                if ($entry->branchId() !== $branchId || $entry->categoryId() !== $categoryId) {
                    throw new \InvalidArgumentException('entry branch/category не совпадает.');
                }
                BranchCategoryEntryModel::query()->create([
                    'branch_id' => $entry->branchId(),
                    'category_id' => $entry->categoryId(),
                    'entry_kind' => $entry->entryKind()->value,
                    'entry_id' => $entry->entryId(),
                    'sort_order' => $entry->sortOrder(),
                ]);
            }
        });
    }

    public function deleteByEntry(int $branchId, BranchMenuEntryKind $entryKind, int $entryId): void
    {
        BranchCategoryEntryModel::query()
            ->where('branch_id', $branchId)
            ->where('entry_kind', $entryKind->value)
            ->where('entry_id', $entryId)
            ->delete();
    }

    private function toDomain(BranchCategoryEntryModel $row): BranchCategoryEntry
    {
        return new BranchCategoryEntry(
            branchId: (int) $row->branch_id,
            categoryId: (int) $row->category_id,
            entryKind: BranchMenuEntryKind::from((string) $row->entry_kind),
            entryId: (int) $row->entry_id,
            sortOrder: (int) $row->sort_order,
            id: (int) $row->id,
        );
    }
}
