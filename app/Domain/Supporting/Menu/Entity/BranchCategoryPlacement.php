<?php

namespace App\Domain\Supporting\Menu\Entity;

/**
 * Включение глобальной категории в витрину филиала (sort + included).
 * Имя/роли категории — только в Catalog\Category.
 */
final class BranchCategoryPlacement
{
    public function __construct(
        private readonly int $branchId,
        private readonly int $categoryId,
        private readonly int $sortOrder,
        private readonly bool $isIncluded,
        private readonly ?int $id = null,
    ) {
        if ($this->branchId < 1) {
            throw new \InvalidArgumentException('branch_id должен быть положительным.');
        }
        if ($this->categoryId < 1) {
            throw new \InvalidArgumentException('category_id должен быть положительным.');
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

    public function sortOrder(): int
    {
        return $this->sortOrder;
    }

    public function isIncluded(): bool
    {
        return $this->isIncluded;
    }
}
