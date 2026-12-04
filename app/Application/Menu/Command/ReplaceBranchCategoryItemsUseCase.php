<?php

namespace App\Application\Menu\Command;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Application\Menu\Service\BranchCategoryItemsValidator;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Menu\Entity\BranchCategoryEntry;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;

/**
 * Полная замена витринных позиций категории на филиале.
 */
final class ReplaceBranchCategoryItemsUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly CategoryRepository $categories,
        private readonly BranchCategoryPlacementRepository $placements,
        private readonly BranchCategoryEntryRepository $entries,
        private readonly BranchCategoryItemsValidator $itemsValidator,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @param  list<array{entry_kind: string, entry_id: int, sort_order: int}>  $items
     * @return array<string, mixed>
     */
    public function execute(int $branchId, int $categoryId, array $items): array
    {
        $this->branches->assertBranchExists($branchId);

        $category = $this->categories->findById($categoryId);
        $placement = $this->placements->find($branchId, $categoryId);
        if ($category === null || $placement === null) {
            throw new \InvalidArgumentException('Категория не найдена в витрине филиала.');
        }

        $this->itemsValidator->assertValid($branchId, $items);

        $mapped = [];
        foreach ($items as $item) {
            $mapped[] = new BranchCategoryEntry(
                branchId: $branchId,
                categoryId: $categoryId,
                entryKind: BranchMenuEntryKind::from($item['entry_kind']),
                entryId: (int) $item['entry_id'],
                sortOrder: (int) $item['sort_order'],
            );
        }
        $this->entries->replaceForBranchCategory($branchId, $categoryId, $mapped);

        return $this->presenter->category(
            $category,
            $placement,
            $this->entries->listByBranchAndCategory($branchId, $categoryId),
        );
    }
}
