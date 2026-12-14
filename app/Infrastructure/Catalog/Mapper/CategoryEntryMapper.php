<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\CategoryEntry;
use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Infrastructure\Catalog\Model\CategoryEntryModel;

final class CategoryEntryMapper
{
    public function toDomain(CategoryEntryModel $row): CategoryEntry
    {
        return new CategoryEntry(
            categoryId: (int) $row->category_id,
            entryKind: CatalogEntryKind::from((string) $row->entry_kind),
            entryId: (int) $row->entry_id,
            sortOrder: (int) $row->sort_order,
            id: (int) $row->id,
        );
    }
}
