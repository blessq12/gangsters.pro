<?php

namespace App\Domain\Supporting\Catalog\Entity;

/**
 * Цена набора в каталоге. Не колонка на CAT_sets.
 */
final class SetPrice
{
    public function __construct(
        private readonly int $setId,
        private readonly bool $isAvailable,
        private readonly int $priceKopecks,
        private readonly ?int $id = null,
    ) {
        if ($this->setId < 1) {
            throw new \InvalidArgumentException('set_id должен быть положительным.');
        }
        if ($this->priceKopecks < 0) {
            throw new \InvalidArgumentException('Цена не может быть отрицательной.');
        }
    }

    public function id(): ?int
    {
        return $this->id;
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
