<?php

namespace App\Domain\Supporting\Menu\Entity;

use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;

/**
 * Позиция витрины: entry (product|set) внутри глобальной категории на филиале.
 */
final class BranchCategoryEntry
{
    public function __construct(
        private readonly int $branchId,
        private readonly int $categoryId,
        private readonly BranchMenuEntryKind $entryKind,
        private readonly int $entryId,
        private readonly int $sortOrder,
        private readonly ?int $id = null,
    ) {
        if ($this->branchId < 1) {
            throw new \InvalidArgumentException('branch_id должен быть положительным.');
        }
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

    public function branchId(): int
    {
        return $this->branchId;
    }

    public function categoryId(): int
    {
        return $this->categoryId;
    }

    public function entryKind(): BranchMenuEntryKind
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
