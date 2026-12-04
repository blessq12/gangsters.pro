<?php

namespace App\Domain\Supporting\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchCategoryEntry;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;

interface BranchCategoryEntryRepository
{
    /**
     * @return list<BranchCategoryEntry>
     */
    public function listByBranch(int $branchId): array;

    /**
     * @return list<BranchCategoryEntry>
     */
    public function listByBranchAndCategory(int $branchId, int $categoryId): array;

    /**
     * @param  list<BranchCategoryEntry>  $entries
     */
    public function replaceForBranchCategory(int $branchId, int $categoryId, array $entries): void;

    public function deleteByEntry(int $branchId, BranchMenuEntryKind $entryKind, int $entryId): void;
}
