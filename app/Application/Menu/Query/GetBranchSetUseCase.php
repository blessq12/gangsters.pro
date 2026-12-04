<?php

namespace App\Application\Menu\Query;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;

/**
 * Один набор: Catalog Set + BranchSetOffer.
 */
final class GetBranchSetUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly SetRepository $sets,
        private readonly BranchSetOfferRepository $offers,
        private readonly BranchEntryTagRepository $entryTags,
        private readonly BranchMenuStructurePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(int $branchId, int $id): array
    {
        $this->branches->assertBranchExists($branchId);

        $set = $this->sets->findById($id);
        $offer = $this->offers->find($branchId, $id);
        if ($set === null || $offer === null) {
            throw new \InvalidArgumentException('Набор не найден.');
        }

        return $this->presenter->set(
            $set,
            $offer,
            $this->entryTags->findTagIdsForEntry($branchId, BranchMenuEntryKind::Set, $id),
        );
    }
}
