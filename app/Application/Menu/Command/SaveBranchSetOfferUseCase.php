<?php

namespace App\Application\Menu\Command;

use App\Application\Menu\Presenter\BranchMenuStructurePresenter;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;

/**
 * Оффер набора на филиале: только price + availability.
 */
final class SaveBranchSetOfferUseCase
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
    public function execute(int $branchId, int $setId, bool $isAvailable, int $priceKopecks): array
    {
        $this->branches->assertBranchExists($branchId);

        $set = $this->sets->findById($setId);
        if ($set === null) {
            throw new \InvalidArgumentException('Набор справочника не найден.');
        }
        if ($priceKopecks < 0) {
            throw new \InvalidArgumentException('Цена не может быть отрицательной.');
        }

        $this->offers->save(new BranchSetOffer(
            branchId: $branchId,
            setId: $setId,
            isAvailable: $isAvailable,
            priceKopecks: $priceKopecks,
        ));

        $offer = $this->offers->find($branchId, $setId);
        if ($offer === null) {
            throw new \RuntimeException('Не удалось прочитать оффер.');
        }

        return $this->presenter->set(
            $set,
            $offer,
            $this->entryTags->findTagIdsForEntry($branchId, BranchMenuEntryKind::Set, $setId),
        );
    }
}
