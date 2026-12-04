<?php

namespace App\Application\Menu\Query;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;

/**
 * Наборы на филиале: Catalog Set + BranchSetOffer (+ tag assigns).
 */
final class ListBranchSetsUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly SetRepository $sets,
        private readonly BranchSetOfferRepository $offers,
        private readonly BranchEntryTagRepository $entryTags,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @return array{branch_id: int, items: list<array<string, mixed>>}
     */
    public function execute(int $branchId): array
    {
        $this->branches->assertBranchExists($branchId);

        $offers = $this->offers->listByBranch($branchId);
        $setIds = array_map(static fn ($offer): int => $offer->setId(), $offers);
        $setsById = [];
        foreach ($this->sets->findByIds($setIds) as $set) {
            $setsById[$set->id()] = $set;
        }
        $tagIdsBySet = $this->entryTags->findTagIdsForEntries(
            $branchId,
            BranchMenuEntryKind::Set,
            $setIds,
        );

        $items = [];
        foreach ($offers as $offer) {
            $set = $setsById[$offer->setId()] ?? null;
            if ($set === null) {
                continue;
            }
            $items[] = $this->presenter->set(
                $set,
                $offer,
                $tagIdsBySet[$set->id()] ?? [],
            );
        }

        return [
            'branch_id' => $branchId,
            'items' => $items,
        ];
    }
}
