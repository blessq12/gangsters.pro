<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Repository\EntryTagRepository;
use App\Infrastructure\Catalog\Model\EntryTagAssignModel;
use Illuminate\Support\Facades\DB;

final class EloquentEntryTagRepository implements EntryTagRepository
{
    public function findTagIdsForEntry(CatalogEntryKind $entryKind, int $entryId): array
    {
        return EntryTagAssignModel::query()
            ->where('entry_kind', $entryKind->value)
            ->where('entry_id', $entryId)
            ->orderBy('tag_id')
            ->pluck('tag_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function findTagIdsForEntries(CatalogEntryKind $entryKind, array $entryIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $entryIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [];
        }
        $rows = EntryTagAssignModel::query()
            ->where('entry_kind', $entryKind->value)
            ->whereIn('entry_id', $ids)
            ->orderBy('tag_id')
            ->get();
        foreach ($rows as $row) {
            $out[(int) $row->entry_id][] = (int) $row->tag_id;
        }

        return $out;
    }

    public function syncEntryTags(CatalogEntryKind $entryKind, int $entryId, array $tagIds): void
    {
        DB::transaction(function () use ($entryKind, $entryId, $tagIds): void {
            EntryTagAssignModel::query()
                ->where('entry_kind', $entryKind->value)
                ->where('entry_id', $entryId)
                ->delete();
            $unique = array_values(array_unique(array_filter(
                array_map(static fn ($id) => (int) $id, $tagIds),
                static fn (int $id): bool => $id > 0,
            )));
            foreach ($unique as $tagId) {
                EntryTagAssignModel::query()->create([
                    'tag_id' => $tagId,
                    'entry_kind' => $entryKind->value,
                    'entry_id' => $entryId,
                ]);
            }
        });
    }

    public function deleteByEntry(CatalogEntryKind $entryKind, int $entryId): void
    {
        EntryTagAssignModel::query()
            ->where('entry_kind', $entryKind->value)
            ->where('entry_id', $entryId)
            ->delete();
    }

    public function deleteByTagId(int $tagId): void
    {
        EntryTagAssignModel::query()->where('tag_id', $tagId)->delete();
    }
}
