<?php

namespace App\Domain\Supporting\Catalog\Entity;

/**
 * Цена товара в каталоге: (product[, size_code]).
 * Без сетки — size_code = null. Не колонка на CAT_items / CAT_item_sizes.
 */
final class ItemPrice
{
    public function __construct(
        private readonly int $productId,
        private readonly bool $isAvailable,
        private readonly int $priceKopecks,
        private readonly ?int $id = null,
        private readonly ?string $sizeCode = null,
    ) {
        if ($this->productId < 1) {
            throw new \InvalidArgumentException('product_id должен быть положительным.');
        }
        if ($this->priceKopecks < 0) {
            throw new \InvalidArgumentException('Цена не может быть отрицательной.');
        }
        if ($this->sizeCode !== null && trim($this->sizeCode) === '') {
            throw new \InvalidArgumentException('size_code не может быть пустым.');
        }
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function productId(): int
    {
        return $this->productId;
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
