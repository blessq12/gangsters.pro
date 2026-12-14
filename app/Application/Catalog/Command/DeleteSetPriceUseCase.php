<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Repository\CategoryEntryRepository;
use App\Domain\Supporting\Catalog\Repository\EntryTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;

final class DeleteSetPriceUseCase
{
    public function __construct(
        private readonly SetRepository $sets,
        private readonly SetPriceRepository $prices,
        private readonly CategoryEntryRepository $entries,
        private readonly EntryTagRepository $entryTags,
    ) {}

    public function execute(int $setId): void
    {
        if ($this->sets->findById($setId) === null) {
            throw new \InvalidArgumentException('Набор не найден.');
        }
        $this->prices->delete($setId);
        $this->entries->deleteByEntry(CatalogEntryKind::Set, $setId);
        $this->entryTags->deleteByEntry(CatalogEntryKind::Set, $setId);
    }
}
