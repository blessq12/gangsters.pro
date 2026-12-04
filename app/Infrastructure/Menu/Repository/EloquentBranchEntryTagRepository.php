<?php

namespace App\Infrastructure\Menu\Repository;

use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Infrastructure\Menu\Model\BranchEntryTagAssignModel;
use Illuminate\Support\Facades\DB;

final class EloquentBranchEntryTagRepository implements BranchEntryTagRepository
{
    public function findTagIdsForEntry(int $branchId, BranchMenuEntryKind $entryKind, int $entryId): array
    {
        return BranchEntryTagAssignModel::query()
            ->where('branch_id', $branchId)
            ->where('entry_kind', $entryKind->value)
            ->where('entry_id', $entryId)
            ->orderBy('tag_id')
            ->pluck('tag_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function findTagIdsForEntries(int $branchId, BranchMenuEntryKind $entryKind, array $entryIds): array
    {
        $entryIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $entryIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($entryIds === []) {
            return [];
        }

        $rows = BranchEntryTagAssignModel::query()
            ->where('branch_id', $branchId)
            ->where('entry_kind', $entryKind->value)
            ->whereIn('entry_id', $entryIds)
            ->orderBy('entry_id')
            ->orderBy('tag_id')
            ->get(['entry_id', 'tag_id']);

        $map = [];
        foreach ($rows as $row) {
            if (! $row instanceof BranchEntryTagAssignModel) {
                continue;
            }
            $eid = (int) $row->entry_id;
            $map[$eid] ??= [];
            $map[$eid][] = (int) $row->tag_id;
        }

        return $map;
    }

    public function syncEntryTags(int $branchId, BranchMenuEntryKind $entryKind, int $entryId, array $tagIds): void
    {
        DB::transaction(function () use ($branchId, $entryKind, $entryId, $tagIds): void {
            $this->deleteByEntry($branchId, $entryKind, $entryId);

            $normalized = array_values(array_unique(array_filter(
                array_map(static fn ($id): int => (int) $id, $tagIds),
                static fn (int $id): bool => $id > 0,
            )));

            foreach ($normalized as $tagId) {
                BranchEntryTagAssignModel::query()->create([
                    'branch_id' => $branchId,
                    'tag_id' => $tagId,
                    'entry_kind' => $entryKind->value,
                    'entry_id' => $entryId,
                ]);
            }
        });
    }

    public function deleteByEntry(int $branchId, BranchMenuEntryKind $entryKind, int $entryId): void
    {
        BranchEntryTagAssignModel::query()
            ->where('branch_id', $branchId)
            ->where('entry_kind', $entryKind->value)
            ->where('entry_id', $entryId)
            ->delete();
    }

    public function deleteByTagId(int $tagId): void
    {
        BranchEntryTagAssignModel::query()->where('tag_id', $tagId)->delete();
    }
}
