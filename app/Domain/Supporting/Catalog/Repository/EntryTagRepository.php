<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;

interface EntryTagRepository
{
    /**
     * @return list<int>
     */
    public function findTagIdsForEntry(CatalogEntryKind $entryKind, int $entryId): array;

    /**
     * @param  list<int>  $entryIds
     * @return array<int, list<int>>
     */
    public function findTagIdsForEntries(CatalogEntryKind $entryKind, array $entryIds): array;

    /**
     * @param  list<int>  $tagIds
     */
    public function syncEntryTags(CatalogEntryKind $entryKind, int $entryId, array $tagIds): void;

    public function deleteByEntry(CatalogEntryKind $entryKind, int $entryId): void;

    public function deleteByTagId(int $tagId): void;
}
