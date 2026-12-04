<?php

namespace App\Application\Menu\Command;

use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;

/**
 * Убирает оффер набора с филиала (+ tags/entries). Справочный Set в Catalog остаётся.
 */
final class DeleteBranchSetUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly BranchSetOfferRepository $offers,
        private readonly BranchEntryTagRepository $entryTags,
        private readonly BranchCategoryEntryRepository $entries,
    ) {}

    /**
     * @return array{ok: true}
     */
    public function execute(int $branchId, int $id): array
    {
        $this->branches->assertBranchExists($branchId);

        $this->entryTags->deleteByEntry($branchId, BranchMenuEntryKind::Set, $id);
        $this->entries->deleteByEntry($branchId, BranchMenuEntryKind::Set, $id);
        $this->offers->delete($branchId, $id);

        return ['ok' => true];
    }
}
