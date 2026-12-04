<?php

namespace App\Domain\Supporting\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchSetOffer;

interface BranchSetOfferRepository
{
    public function find(int $branchId, int $setId): ?BranchSetOffer;

    /**
     * @param  list<int>  $setIds
     * @return list<BranchSetOffer>
     */
    public function findByBranchAndSetIds(int $branchId, array $setIds): array;

    /**
     * @return list<BranchSetOffer>
     */
    public function listByBranch(int $branchId): array;

    /**
     * @return list<BranchSetOffer>
     */
    public function listAvailableByBranch(int $branchId): array;

    public function save(BranchSetOffer $offer): void;

    public function delete(int $branchId, int $setId): void;
}
