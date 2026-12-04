<?php

namespace App\Domain\Supporting\Menu\Repository;

use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;

interface BranchEntryTagRepository
{
    /**
     * @return list<int>
     */
    public function findTagIdsForEntry(int $branchId, BranchMenuEntryKind $entryKind, int $entryId): array;

    /**
     * @param  list<int>  $entryIds
     * @return array<int, list<int>> entryId => tagIds
     */
    public function findTagIdsForEntries(int $branchId, BranchMenuEntryKind $entryKind, array $entryIds): array;

    /**
     * @param  list<int>  $tagIds
     */
    public function syncEntryTags(int $branchId, BranchMenuEntryKind $entryKind, int $entryId, array $tagIds): void;

    public function deleteByEntry(int $branchId, BranchMenuEntryKind $entryKind, int $entryId): void;

    public function deleteByTagId(int $tagId): void;
}
