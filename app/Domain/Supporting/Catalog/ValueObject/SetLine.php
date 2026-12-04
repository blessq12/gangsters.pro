<?php

namespace App\Domain\Supporting\Catalog\ValueObject;

/**
 * Строка состава справочного набора: product_id × qty (+ size_code при сетке товара).
 */
final class SetLine
{
    public function __construct(
        private readonly int $productId,
        private readonly int $quantity,
        private readonly ?string $sizeCode = null,
    ) {
        if ($this->productId < 1) {
            throw new \InvalidArgumentException('product_id должен быть положительным.');
        }
        if ($this->quantity < 1) {
            throw new \InvalidArgumentException('quantity должен быть ≥ 1.');
        }
        if ($this->sizeCode !== null && trim($this->sizeCode) === '') {
            throw new \InvalidArgumentException('size_code не может быть пустым.');
        }
    }

    public function productId(): int
    {
        return $this->productId;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function sizeCode(): ?string
    {
        return $this->sizeCode !== null ? trim($this->sizeCode) : null;
    }
}
