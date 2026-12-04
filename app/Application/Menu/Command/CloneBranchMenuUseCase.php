<?php

namespace App\Application\Menu\Command;

use App\Domain\Supporting\Menu\Entity\BranchCategoryEntry;
use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Entity\BranchMenuItem;
use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchMenuRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;

/**
 * Клонирование Menu projection филиала (offers/placements/entries/tags).
 * Catalog Category/Tag/Set — общие, не копируются.
 */
final class CloneBranchMenuUseCase
{
    private const MODE_OVERWRITE = 'overwrite';

    private const MODE_SKIP = 'skip_existing';

    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly BranchMenuRepository $menu,
        private readonly BranchCategoryPlacementRepository $placements,
        private readonly BranchCategoryEntryRepository $entries,
        private readonly BranchSetOfferRepository $setOffers,
        private readonly BranchEntryTagRepository $entryTags,
    ) {}

    /**
     * @param  list<int>  $targetBranchIds
     * @return list<array{
     *     branch_id: int,
     *     menu: array{copied: int, skipped: int},
     *     structure: array{categories: int, tags: int, sets: int, skipped: bool}
     * }>
     */
    public function execute(int $sourceBranchId, array $targetBranchIds, string $mode): array
    {
        $mode = $this->normalizeMode($mode);
        if ($sourceBranchId < 1) {
            throw new \InvalidArgumentException('Некорректный source_branch_id.');
        }
        $this->branches->assertBranchExists($sourceBranchId);

        $targets = $this->normalizeTargets($sourceBranchId, $targetBranchIds);
        $sourceMenu = $this->menu->listByBranch($sourceBranchId);
        $sourceStructure = $this->loadSourceStructure($sourceBranchId);

        $results = [];
        foreach ($targets as $targetId) {
            $results[] = [
                'branch_id' => $targetId,
                'menu' => $this->cloneMenu($targetId, $mode, $sourceMenu),
                'structure' => $this->cloneStructure($targetId, $mode, $sourceStructure),
            ];
        }

        return $results;
    }

    /**
     * @param  list<BranchMenuItem>  $sourceMenu
     * @return array{copied: int, skipped: int}
     */
    private function cloneMenu(int $targetId, string $mode, array $sourceMenu): array
    {
        $existing = $this->menu->findByBranchAndItemIds(
            $targetId,
            array_map(static fn (BranchMenuItem $item): int => $item->catalogItemId(), $sourceMenu),
        );

        $toUpsert = [];
        $skipped = 0;

        foreach ($sourceMenu as $item) {
            $catalogItemId = $item->catalogItemId();
            if ($mode === self::MODE_SKIP && isset($existing[$catalogItemId])) {
                $skipped++;

                continue;
            }

            $toUpsert[] = new BranchMenuItem(
                branchId: $targetId,
                catalogItemId: $catalogItemId,
                isAvailable: $item->isAvailable(),
                priceKopecks: $item->priceKopecks(),
            );
        }

        if ($toUpsert !== []) {
            $this->menu->upsertMany($targetId, $toUpsert);
        }

        return ['copied' => count($toUpsert), 'skipped' => $skipped];
    }

    /**
     * @return array{
     *     placements: list<BranchCategoryPlacement>,
     *     entries: list<BranchCategoryEntry>,
     *     offers: list<BranchSetOffer>,
     *     productTagIds: array<int, list<int>>,
     *     setTagIds: array<int, list<int>>
     * }
     */
    private function loadSourceStructure(int $sourceId): array
    {
        $placements = $this->placements->listByBranch($sourceId);
        $entries = $this->entries->listByBranch($sourceId);
        $offers = $this->setOffers->listByBranch($sourceId);

        $productIds = [];
        $setIds = [];
        foreach ($entries as $entry) {
            if ($entry->entryKind() === BranchMenuEntryKind::Product) {
                $productIds[] = $entry->entryId();
            } else {
                $setIds[] = $entry->entryId();
            }
        }
        foreach ($this->menu->listByBranch($sourceId) as $menuItem) {
            $productIds[] = $menuItem->catalogItemId();
        }
        foreach ($offers as $offer) {
            $setIds[] = $offer->setId();
        }
        $productIds = array_values(array_unique($productIds));
        $setIds = array_values(array_unique($setIds));

        return [
            'placements' => $placements,
            'entries' => $entries,
            'offers' => $offers,
            'productTagIds' => $this->entryTags->findTagIdsForEntries(
                $sourceId,
                BranchMenuEntryKind::Product,
                $productIds,
            ),
            'setTagIds' => $this->entryTags->findTagIdsForEntries(
                $sourceId,
                BranchMenuEntryKind::Set,
                $setIds,
            ),
        ];
    }

    /**
     * @param  array{
     *     placements: list<BranchCategoryPlacement>,
     *     entries: list<BranchCategoryEntry>,
     *     offers: list<BranchSetOffer>,
     *     productTagIds: array<int, list<int>>,
     *     setTagIds: array<int, list<int>>
     * }  $source
     * @return array{categories: int, tags: int, sets: int, skipped: bool}
     */
    private function cloneStructure(int $targetId, string $mode, array $source): array
    {
        if ($mode === self::MODE_SKIP && $this->targetHasStructure($targetId)) {
            return ['categories' => 0, 'tags' => 0, 'sets' => 0, 'skipped' => true];
        }

        $placements = [];
        foreach ($source['placements'] as $placement) {
            $placements[] = new BranchCategoryPlacement(
                branchId: $targetId,
                categoryId: $placement->categoryId(),
                sortOrder: $placement->sortOrder(),
                isIncluded: $placement->isIncluded(),
            );
        }
        $this->placements->replaceForBranch($targetId, $placements);

        $entriesByCategory = [];
        foreach ($source['entries'] as $entry) {
            $entriesByCategory[$entry->categoryId()][] = new BranchCategoryEntry(
                branchId: $targetId,
                categoryId: $entry->categoryId(),
                entryKind: $entry->entryKind(),
                entryId: $entry->entryId(),
                sortOrder: $entry->sortOrder(),
            );
        }
        foreach ($entriesByCategory as $categoryId => $entries) {
            $this->entries->replaceForBranchCategory($targetId, $categoryId, $entries);
        }

        foreach ($source['offers'] as $offer) {
            $this->setOffers->save(new BranchSetOffer(
                branchId: $targetId,
                setId: $offer->setId(),
                isAvailable: $offer->isAvailable(),
                priceKopecks: $offer->priceKopecks(),
            ));
            $this->entryTags->syncEntryTags(
                $targetId,
                BranchMenuEntryKind::Set,
                $offer->setId(),
                $source['setTagIds'][$offer->setId()] ?? [],
            );
        }

        $tagAssignCount = 0;
        foreach ($source['productTagIds'] as $productId => $tagIds) {
            $this->entryTags->syncEntryTags(
                $targetId,
                BranchMenuEntryKind::Product,
                (int) $productId,
                $tagIds,
            );
            $tagAssignCount += count($tagIds);
        }
        foreach ($source['setTagIds'] as $tagIds) {
            $tagAssignCount += count($tagIds);
        }

        return [
            'categories' => count($placements),
            'tags' => $tagAssignCount,
            'sets' => count($source['offers']),
            'skipped' => false,
        ];
    }

    private function targetHasStructure(int $targetId): bool
    {
        return $this->placements->listByBranch($targetId) !== []
            || $this->setOffers->listByBranch($targetId) !== [];
    }

    private function normalizeMode(string $mode): string
    {
        $normalized = trim($mode) === '' ? self::MODE_OVERWRITE : trim($mode);
        if (! in_array($normalized, [self::MODE_OVERWRITE, self::MODE_SKIP], true)) {
            throw new \InvalidArgumentException('mode должен быть overwrite или skip_existing.');
        }

        return $normalized;
    }

    /**
     * @param  list<int>  $rawIds
     * @return list<int>
     */
    private function normalizeTargets(int $sourceId, array $rawIds): array
    {
        $ids = [];
        foreach ($rawIds as $rawId) {
            $id = (int) $rawId;
            if ($id < 1) {
                throw new \InvalidArgumentException('Некорректный target_branch_id.');
            }
            if ($id === $sourceId) {
                throw new \InvalidArgumentException('Нельзя клонировать филиал сам в себя.');
            }
            $this->branches->assertBranchExists($id);
            $ids[$id] = $id;
        }

        if ($ids === []) {
            throw new \InvalidArgumentException('Нужен хотя бы один целевой филиал.');
        }

        return array_values($ids);
    }
}
