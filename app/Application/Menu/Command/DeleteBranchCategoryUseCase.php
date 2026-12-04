<?php

namespace App\Application\Menu\Command;

use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;

/**
 * Убирает категорию из витрины филиала (placement + entries).
 * Справочная Category в Catalog не удаляется.
 */
final class DeleteBranchCategoryUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly BranchCategoryPlacementRepository $placements,
        private readonly BranchCategoryEntryRepository $entries,
    ) {}

    /**
     * @return array{ok: true}
     */
    public function execute(int $branchId, int $id): array
    {
        $this->branches->assertBranchExists($branchId);

        $this->entries->replaceForBranchCategory($branchId, $id, []);
        $this->placements->delete($branchId, $id);

        return ['ok' => true];
    }
}
