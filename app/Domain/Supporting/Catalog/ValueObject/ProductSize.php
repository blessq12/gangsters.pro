<?php

namespace App\Domain\Supporting\Catalog\ValueObject;

use App\Domain\Supporting\Catalog\Enum\ProductSizeUnit;

/**
 * Размер порции товара (своя сетка на Product).
 * code стабилен; label — для UI («8 шт», «0.5 л»).
 */
final class ProductSize
{
    public function __construct(
        private readonly string $code,
        private readonly string $label,
        private readonly ProductSizeUnit $unit,
        private readonly ?float $amount,
        private readonly int $sortOrder,
        private readonly bool $isActive = true,
    ) {
        if (trim($this->code) === '') {
            throw new \InvalidArgumentException('code размера обязателен.');
        }
        if (trim($this->label) === '') {
            throw new \InvalidArgumentException('label размера обязателен.');
        }
        if ($this->sortOrder < 0) {
            throw new \InvalidArgumentException('sort_order размера не может быть отрицательным.');
        }
        if ($this->amount !== null && $this->amount <= 0) {
            throw new \InvalidArgumentException('amount размера должен быть > 0.');
        }
    }

    public function code(): string
    {
        return $this->code;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function unit(): ProductSizeUnit
    {
        return $this->unit;
    }

    public function amount(): ?float
    {
        return $this->amount;
    }

    public function sortOrder(): int
    {
        return $this->sortOrder;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }
}
