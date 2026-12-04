<?php

namespace App\Domain\Supporting\Menu\Entity;

/**
 * Филиальный оффер набора: цена + availability. Состав — в Catalog\Set.
 */
final class BranchSetOffer
{
    public function __construct(
        private readonly int $branchId,
        private readonly int $setId,
        private readonly bool $isAvailable,
        private readonly int $priceKopecks,
        private readonly ?int $id = null,
    ) {
        if ($this->branchId < 1) {
            throw new \InvalidArgumentException('branch_id должен быть положительным.');
        }
        if ($this->setId < 1) {
            throw new \InvalidArgumentException('set_id должен быть положительным.');
        }
        if ($this->priceKopecks < 0) {
            throw new \InvalidArgumentException('Цена оффера набора не может быть отрицательной.');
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

    public function setId(): int
    {
        return $this->setId;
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
