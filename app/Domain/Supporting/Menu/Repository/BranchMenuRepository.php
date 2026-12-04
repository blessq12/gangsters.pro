<?php

namespace App\Domain\Supporting\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchMenuItem;

interface BranchMenuRepository
{
    /**
     * @return list<BranchMenuItem>
     */
    public function listByBranch(int $branchId): array;

    /**
     * @return list<BranchMenuItem>
     */
    public function listAvailableByBranch(int $branchId): array;

    /**
     * Legacy: offers с size_code=null, keyed by catalogItemId.
     *
     * @param  list<int>  $catalogItemIds
     * @return array<int, BranchMenuItem>
     */
    public function findByBranchAndItemIds(int $branchId, array $catalogItemIds): array;

    /**
     * @return list<BranchMenuItem>
     */
    public function listByBranchAndProduct(int $branchId, int $catalogItemId): array;

    public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?BranchMenuItem;

    public function upsert(BranchMenuItem $item): BranchMenuItem;

    /**
     * @param  list<BranchMenuItem>  $items
     */
    public function upsertMany(int $branchId, array $items): void;

    public function delete(int $branchId, int $catalogItemId, ?string $sizeCode = null): void;
}
