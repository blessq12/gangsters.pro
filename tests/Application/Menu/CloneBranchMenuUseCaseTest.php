<?php

namespace Tests\Application\Menu;

use App\Application\Menu\Command\CloneBranchMenuUseCase;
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CloneBranchMenuUseCaseTest extends TestCase
{
    public function test_overwrite_menu_from_source_to_target(): void
    {
        $menu = $this->menuRepo([
            1 => [new BranchMenuItem(1, 10, true, 15_000)],
            2 => [new BranchMenuItem(2, 10, false, 9_000)],
        ]);

        $useCase = $this->useCase($menu);
        $result = $useCase->execute(1, [2], 'overwrite');

        $this->assertSame(1, $result[0]['menu']['copied']);
        $this->assertSame(0, $result[0]['menu']['skipped']);
        $saved = $menu->findByBranchAndItemIds(2, [10])[10];
        $this->assertTrue($saved->isAvailable());
        $this->assertSame(15_000, $saved->priceKopecks());
    }

    public function test_skip_existing_menu_keeps_target_price(): void
    {
        $menu = $this->menuRepo([
            1 => [new BranchMenuItem(1, 10, true, 15_000)],
            2 => [new BranchMenuItem(2, 10, false, 9_000)],
        ]);

        $useCase = $this->useCase($menu);
        $result = $useCase->execute(1, [2], 'skip_existing');

        $this->assertSame(0, $result[0]['menu']['copied']);
        $this->assertSame(1, $result[0]['menu']['skipped']);
        $saved = $menu->findByBranchAndItemIds(2, [10])[10];
        $this->assertSame(9_000, $saved->priceKopecks());
    }

    public function test_clone_structure_copies_projection_ids_without_remap(): void
    {
        $menu = $this->menuRepo([1 => [new BranchMenuItem(1, 10, true, 15_000)]]);

        $placements = $this->createMock(BranchCategoryPlacementRepository::class);
        $placements->method('listByBranch')->willReturnCallback(
            static fn (int $branchId): array => $branchId === 1
                ? [new BranchCategoryPlacement(1, 3, 0, true, 1)]
                : [],
        );
        $savedPlacements = null;
        $placements->expects($this->once())->method('replaceForBranch')->willReturnCallback(
            function (int $branchId, array $list) use (&$savedPlacements): void {
                $this->assertSame(2, $branchId);
                $savedPlacements = $list;
            },
        );

        $entries = $this->createMock(BranchCategoryEntryRepository::class);
        $entries->method('listByBranch')->willReturn([
            new BranchCategoryEntry(1, 3, BranchMenuEntryKind::Product, 10, 0),
            new BranchCategoryEntry(1, 3, BranchMenuEntryKind::Set, 7, 1),
        ]);
        $entries->expects($this->once())->method('replaceForBranchCategory')->with(
            2,
            3,
            $this->callback(function (array $list): bool {
                $this->assertCount(2, $list);
                $this->assertSame(10, $list[0]->entryId());
                $this->assertSame(7, $list[1]->entryId());
                $this->assertSame(2, $list[0]->branchId());

                return true;
            }),
        );

        $offers = $this->createMock(BranchSetOfferRepository::class);
        $offers->method('listByBranch')->willReturnCallback(
            static fn (int $branchId): array => $branchId === 1
                ? [new BranchSetOffer(1, 7, true, 50_000, 1)]
                : [],
        );
        $offers->expects($this->once())->method('save')->with(
            $this->callback(function (BranchSetOffer $offer): bool {
                $this->assertSame(2, $offer->branchId());
                $this->assertSame(7, $offer->setId());
                $this->assertSame(50_000, $offer->priceKopecks());

                return true;
            }),
        );

        $entryTags = $this->createMock(BranchEntryTagRepository::class);
        $entryTags->method('findTagIdsForEntries')->willReturnCallback(
            function (int $branchId, BranchMenuEntryKind $kind, array $ids): array {
                if ($kind === BranchMenuEntryKind::Product) {
                    return [10 => [5]];
                }

                return [7 => [5]];
            },
        );
        $entryTags->expects($this->exactly(2))->method('syncEntryTags');

        $useCase = $this->useCase($menu, $placements, $entries, $offers, $entryTags);
        $result = $useCase->execute(1, [2], 'overwrite');

        $this->assertSame(
            ['categories' => 1, 'tags' => 2, 'sets' => 1, 'skipped' => false],
            $result[0]['structure'],
        );
        $this->assertCount(1, $savedPlacements);
        $this->assertSame(2, $savedPlacements[0]->branchId());
        $this->assertSame(3, $savedPlacements[0]->categoryId());
    }

    public function test_skip_existing_does_not_touch_structure_when_target_has_it(): void
    {
        $menu = $this->menuRepo([1 => [new BranchMenuItem(1, 10, true, 15_000)]]);

        $placements = $this->createMock(BranchCategoryPlacementRepository::class);
        $placements->method('listByBranch')->willReturnCallback(
            static fn (int $branchId): array => $branchId === 2
                ? [new BranchCategoryPlacement(2, 9, 0, true)]
                : [],
        );
        $placements->expects($this->never())->method('replaceForBranch');

        $offers = $this->createMock(BranchSetOfferRepository::class);
        $offers->method('listByBranch')->willReturn([]);
        $offers->expects($this->never())->method('save');

        $useCase = $this->useCase($menu, $placements, null, $offers);
        $result = $useCase->execute(1, [2], 'skip_existing');

        $this->assertTrue($result[0]['structure']['skipped']);
    }

    /**
     * @param  array<int, list<BranchMenuItem>>  $byBranch
     */
    private function menuRepo(array $byBranch): BranchMenuRepository
    {
        return new class($byBranch) implements BranchMenuRepository
        {
            /** @param  array<int, list<BranchMenuItem>>  $byBranch */
            public function __construct(private array $byBranch) {}

            public function listByBranch(int $branchId): array
            {
                return $this->byBranch[$branchId] ?? [];
            }

            public function listAvailableByBranch(int $branchId): array
            {
                return array_values(array_filter(
                    $this->listByBranch($branchId),
                    static fn (BranchMenuItem $item): bool => $item->isAvailable(),
                ));
            }

            public function findByBranchAndItemIds(int $branchId, array $catalogItemIds): array
            {
                $indexed = [];
                foreach ($this->listByBranch($branchId) as $item) {
                    if ($item->sizeCode() !== null) {
                        continue;
                    }
                    if (in_array($item->catalogItemId(), $catalogItemIds, true)) {
                        $indexed[$item->catalogItemId()] = $item;
                    }
                }

                return $indexed;
            }

            public function listByBranchAndProduct(int $branchId, int $catalogItemId): array
            {
                return array_values(array_filter(
                    $this->listByBranch($branchId),
                    static fn (BranchMenuItem $item): bool => $item->catalogItemId() === $catalogItemId,
                ));
            }

            public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?BranchMenuItem
            {
                foreach ($this->listByBranch($branchId) as $item) {
                    if ($item->catalogItemId() !== $catalogItemId) {
                        continue;
                    }
                    if ($item->sizeCode() === $sizeCode) {
                        return $item;
                    }
                }

                return null;
            }

            public function upsert(BranchMenuItem $item): BranchMenuItem
            {
                $this->upsertMany($item->branchId(), [$item]);

                return $item;
            }

            public function upsertMany(int $branchId, array $items): void
            {
                $byKey = [];
                foreach ($this->listByBranch($branchId) as $item) {
                    $byKey[$item->catalogItemId().'|'.($item->sizeCode() ?? '')] = $item;
                }
                foreach ($items as $item) {
                    $byKey[$item->catalogItemId().'|'.($item->sizeCode() ?? '')] = $item;
                }
                $this->byBranch[$branchId] = array_values($byKey);
            }

            public function delete(int $branchId, int $catalogItemId, ?string $sizeCode = null): void {}
        };
    }

    /**
     * @param  (BranchCategoryPlacementRepository&MockObject)|null  $placements
     * @param  (BranchCategoryEntryRepository&MockObject)|null  $entries
     * @param  (BranchSetOfferRepository&MockObject)|null  $offers
     * @param  (BranchEntryTagRepository&MockObject)|null  $entryTags
     */
    private function useCase(
        BranchMenuRepository $menu,
        ?BranchCategoryPlacementRepository $placements = null,
        ?BranchCategoryEntryRepository $entries = null,
        ?BranchSetOfferRepository $offers = null,
        ?BranchEntryTagRepository $entryTags = null,
    ): CloneBranchMenuUseCase {
        $branches = $this->createMock(MenuBranchLookupPort::class);
        $branches->method('assertBranchExists');

        $defaultPlacements = $this->createMock(BranchCategoryPlacementRepository::class);
        $defaultPlacements->method('listByBranch')->willReturn([]);
        $defaultPlacements->method('replaceForBranch');

        $defaultEntries = $this->createMock(BranchCategoryEntryRepository::class);
        $defaultEntries->method('listByBranch')->willReturn([]);
        $defaultEntries->method('replaceForBranchCategory');

        $defaultOffers = $this->createMock(BranchSetOfferRepository::class);
        $defaultOffers->method('listByBranch')->willReturn([]);
        $defaultOffers->method('save');

        $defaultTags = $this->createMock(BranchEntryTagRepository::class);
        $defaultTags->method('findTagIdsForEntries')->willReturn([]);
        $defaultTags->method('syncEntryTags');

        return new CloneBranchMenuUseCase(
            $branches,
            $menu,
            $placements ?? $defaultPlacements,
            $entries ?? $defaultEntries,
            $offers ?? $defaultOffers,
            $entryTags ?? $defaultTags,
        );
    }
}
