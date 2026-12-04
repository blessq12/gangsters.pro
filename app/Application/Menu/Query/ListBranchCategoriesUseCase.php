<?php

namespace App\Application\Menu\Query;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;

/**
 * Витрина филиала: placements + справочные категории + entries.
 */
final class ListBranchCategoriesUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly CategoryRepository $categories,
        private readonly BranchCategoryPlacementRepository $placements,
        private readonly BranchCategoryEntryRepository $entries,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @return array{branch_id: int, items: list<array<string, mixed>>}
     */
    public function execute(int $branchId): array
    {
        $this->branches->assertBranchExists($branchId);

        $items = [];
        foreach ($this->placements->listByBranch($branchId) as $placement) {
            $category = $this->categories->findById($placement->categoryId());
            if ($category === null) {
                continue;
            }
            $items[] = $this->presenter->category(
                $category,
                $placement,
                $this->entries->listByBranchAndCategory($branchId, $category->id()),
            );
        }

        return [
            'branch_id' => $branchId,
            'items' => $items,
        ];
    }
}
