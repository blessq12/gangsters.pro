<?php

namespace App\Domain\Supporting\Catalog\Entity;

use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;

/**
 * Членство товара/набора в категории (порядок витрины). Без branch_id.
 */
final class CategoryEntry
{
    public function __construct(
        private readonly int $categoryId,
        private readonly CatalogEntryKind $entryKind,
        private readonly int $entryId,
        private readonly int $sortOrder,
        private readonly ?int $id = null,
    ) {
        if ($this->categoryId < 1) {
            throw new \InvalidArgumentException('category_id должен быть положительным.');
        }
        if ($this->entryId < 1) {
            throw new \InvalidArgumentException('entry_id должен быть положительным.');
        }
        if ($this->sortOrder < 0) {
            throw new \InvalidArgumentException('sort_order не может быть отрицательным.');
        }
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function categoryId(): int
    {
        return $this->categoryId;
    }

    public function entryKind(): CatalogEntryKind
    {
        return $this->entryKind;
    }

    public function entryId(): int
    {
        return $this->entryId;
    }

    public function sortOrder(): int
    {
        return $this->sortOrder;
    }
}
