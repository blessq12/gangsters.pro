<?php

namespace App\Domain\Supporting\Catalog\Port;

/**
 * Публичная витрина: branch_id — только guard активности филиала, не источник цен.
 */
interface CatalogBranchLookupPort
{
    public function assertBranchExists(int $branchId): void;

    public function assertBranchActive(int $branchId): void;
}
