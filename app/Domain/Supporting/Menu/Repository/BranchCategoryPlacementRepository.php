<?php

namespace App\Domain\Supporting\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;

interface BranchCategoryPlacementRepository
{
    public function find(int $branchId, int $categoryId): ?BranchCategoryPlacement;

    /**
     * @return list<BranchCategoryPlacement>
     */
    public function listByBranch(int $branchId): array;

    /**
     * @return list<BranchCategoryPlacement>
     */
    public function listIncludedByBranch(int $branchId): array;

    public function save(BranchCategoryPlacement $placement): void;

    /**
     * @param  list<BranchCategoryPlacement>  $placements
     */
    public function replaceForBranch(int $branchId, array $placements): void;

    public function delete(int $branchId, int $categoryId): void;
}
