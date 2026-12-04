<?php

namespace App\Application\Menu\Query;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;

/**
 * Одна категория витрины филиала (Catalog Category + placement + entries).
 */
final class GetBranchCategoryUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly CategoryRepository $categories,
        private readonly BranchCategoryPlacementRepository $placements,
        private readonly BranchCategoryEntryRepository $entries,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(int $branchId, int $id): array
    {
        $this->branches->assertBranchExists($branchId);

        $category = $this->categories->findById($id);
        $placement = $this->placements->find($branchId, $id);
        if ($category === null || $placement === null) {
            throw new \InvalidArgumentException('Категория не найдена.');
        }

        return $this->presenter->category(
            $category,
            $placement,
            $this->entries->listByBranchAndCategory($branchId, $id),
        );
    }
}
