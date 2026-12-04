<?php

namespace App\Domain\Supporting\Menu\Entity;

/**
 * Offer товара на филиале: (branch, product[, size_code]).
 * Без сетки — size_code = null.
 */
final class BranchMenuItem
{
    public function __construct(
        private readonly int $branchId,
        private readonly int $catalogItemId,
        private readonly bool $isAvailable,
        private readonly int $priceKopecks,
        private readonly ?int $id = null,
        private readonly ?string $sizeCode = null,
    ) {
        if ($this->branchId < 1) {
            throw new \InvalidArgumentException('branch_id должен быть положительным.');
        }
        if ($this->catalogItemId < 1) {
            throw new \InvalidArgumentException('catalog_item_id должен быть положительным.');
        }
        if ($this->priceKopecks < 0) {
            throw new \InvalidArgumentException('Цена меню не может быть отрицательной.');
        }
        if ($this->sizeCode !== null && trim($this->sizeCode) === '') {
            throw new \InvalidArgumentException('size_code не может быть пустым.');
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

    public function catalogItemId(): int
    {
        return $this->catalogItemId;
    }

    public function sizeCode(): ?string
    {
        return $this->sizeCode !== null ? trim($this->sizeCode) : null;
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function priceKopecks(): int
    {
        return $this->priceKopecks;
    }
}
