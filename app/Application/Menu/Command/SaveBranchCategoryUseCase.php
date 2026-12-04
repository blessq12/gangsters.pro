<?php

namespace App\Application\Menu\Command;

use App\Application\Menu\DTO\SaveBranchCategoryDto;
use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Application\Menu\Service\BranchCategoryItemsValidator;
use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Menu\Entity\BranchCategoryEntry;
use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;
use Illuminate\Support\Str;

/**
 * Справочная Category + placement/entries на филиале.
 * Филиал не владеет именем — оно в Catalog.
 */
final class SaveBranchCategoryUseCase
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
     * @return array<string, mixed>
     */
    public function execute(SaveBranchCategoryDto $dto): array
    {
        $this->branches->assertBranchExists($dto->branchId);

        $name = trim($dto->name);
        if ($name === '') {
            throw new \InvalidArgumentException('Нужно название категории.');
        }

        if ($dto->items !== null) {
            $this->itemsValidator->assertValid($dto->branchId, $dto->items);
        }

        $slug = trim((string) $dto->slug);
        if ($slug === '') {
            $slug = Str::slug($name);
            if ($slug === '') {
                $slug = 'category';
            }
        }

        if ($dto->id === null) {
            $category = Category::create(
                name: $name,
                slug: $this->uniqueSlug($slug),
                isActive: true,
                sortOrder: $dto->sortOrder,
            );
            $this->categories->save($category);
        } else {
            $existing = $this->categories->findById($dto->id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Категория не найдена.');
            }
            $category = Category::restore(
                id: $existing->id(),
                name: $name,
                slug: $this->uniqueSlug($slug, $existing->id()),
                isActive: $existing->isActive(),
                sortOrder: $dto->sortOrder,
            );
            $this->categories->save($category);
        }

        $placement = new BranchCategoryPlacement(
            branchId: $dto->branchId,
            categoryId: $category->id(),
            sortOrder: $dto->sortOrder,
            isIncluded: $dto->isActive,
        );
        $this->placements->save($placement);

        if ($dto->items !== null) {
            $this->entries->replaceForBranchCategory(
                $dto->branchId,
                $category->id(),
                $this->mapEntries($dto->branchId, $category->id(), $dto->items),
            );
        }

        $savedPlacement = $this->placements->find($dto->branchId, $category->id());
        if ($savedPlacement === null) {
            throw new \RuntimeException('Не удалось прочитать placement категории.');
        }

        return $this->presenter->category(
            $category,
            $savedPlacement,
            $this->entries->listByBranchAndCategory($dto->branchId, $category->id()),
        );
    }

    private function uniqueSlug(string $slug, ?int $exceptId = null): string
    {
        $base = $slug;
        $candidate = $base;
        $suffix = 2;
        while (true) {
            $found = $this->categories->findBySlug($candidate);
            if ($found === null || ($exceptId !== null && $found->id() === $exceptId)) {
                return $candidate;
            }
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }
    }

    /**
     * @param  list<array{entry_kind: string, entry_id: int, sort_order: int}>  $items
     * @return list<BranchCategoryEntry>
     */
    private function mapEntries(int $branchId, int $categoryId, array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[] = new BranchCategoryEntry(
                branchId: $branchId,
                categoryId: $categoryId,
                entryKind: BranchMenuEntryKind::from($item['entry_kind']),
                entryId: (int) $item['entry_id'],
                sortOrder: (int) $item['sort_order'],
            );
        }

        return $out;
    }
}
