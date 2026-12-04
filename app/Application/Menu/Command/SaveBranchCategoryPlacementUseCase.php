<?php

namespace App\Application\Menu\Command;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;

/**
 * Включение глобальной категории в витрину филиала (без правки имени/роли).
 */
final class SaveBranchCategoryPlacementUseCase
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
    public function execute(int $branchId, int $categoryId, int $sortOrder, bool $isIncluded): array
    {
        $this->branches->assertBranchExists($branchId);

        $category = $this->categories->findById($categoryId);
        if ($category === null) {
            throw new \InvalidArgumentException('Категория справочника не найдена.');
        }

        $placement = new BranchCategoryPlacement(
            branchId: $branchId,
            categoryId: $categoryId,
            sortOrder: $sortOrder,
            isIncluded: $isIncluded,
        );
        $this->placements->save($placement);

        $saved = $this->placements->find($branchId, $categoryId);
        if ($saved === null) {
            throw new \RuntimeException('Не удалось прочитать placement.');
        }

        return $this->presenter->category(
            $category,
            $saved,
            $this->entries->listByBranchAndCategory($branchId, $categoryId),
        );
    }
}
