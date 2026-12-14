<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\CategoryEntry;
use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;

interface CategoryEntryRepository
{
    /**
     * @return list<CategoryEntry>
     */
    public function listAll(): array;

    /**
     * @return list<CategoryEntry>
     */
    public function listByCategory(int $categoryId): array;

    /**
     * @param  list<CategoryEntry>  $entries
     */
    public function replaceForCategory(int $categoryId, array $entries): void;

    public function deleteByEntry(CatalogEntryKind $entryKind, int $entryId): void;
}
