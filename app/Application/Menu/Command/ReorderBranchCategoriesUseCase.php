<?php

namespace App\Application\Menu\Command;

use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;

/**
 * Порядок категорий в витрине филиала (placements.sort_order).
 */
final class ReorderBranchCategoriesUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly BranchCategoryPlacementRepository $placements,
    ) {}

    /**
     * @param  list<int>  $ids  category_id в нужном порядке
     * @return array{ok: true}
     */
    public function execute(int $branchId, array $ids): array
    {
        $this->branches->assertBranchExists($branchId);

        $byCategory = [];
        foreach ($this->placements->listByBranch($branchId) as $placement) {
            $byCategory[$placement->categoryId()] = $placement;
        }

        foreach (array_values($ids) as $index => $categoryId) {
            $existing = $byCategory[$categoryId] ?? null;
            if ($existing === null) {
                throw new \InvalidArgumentException('Категория не включена в витрину филиала: '.$categoryId.'.');
            }
            $this->placements->save(new BranchCategoryPlacement(
                branchId: $branchId,
                categoryId: $categoryId,
                sortOrder: $index,
                isIncluded: $existing->isIncluded(),
                id: $existing->id(),
            ));
        }

        return ['ok' => true];
    }
}
