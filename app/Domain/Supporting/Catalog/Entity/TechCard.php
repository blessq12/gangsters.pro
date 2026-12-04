<?php

namespace App\Domain\Supporting\Catalog\Entity;

use App\Domain\Supporting\Catalog\ValueObject\TechCardLine;

/**
 * Техкарта товара: при сетке размеров — отдельная карта на (product_id, size_code).
 * Без сетки — size_code = null (legacy 1:1).
 */
final class TechCard
{
    /**
     * @param  list<TechCardLine>  $lines
     */
    private function __construct(
        private readonly int $productId,
        private readonly ?string $sizeCode,
        private readonly array $lines,
    ) {
        if ($this->productId < 1) {
            throw new \InvalidArgumentException('product_id техкарты должен быть положительным.');
        }
        if ($this->sizeCode !== null && trim($this->sizeCode) === '') {
            throw new \InvalidArgumentException('size_code техкарты не может быть пустым.');
        }
    }

    /**
     * @param  list<TechCardLine>  $lines
     */
    public static function forProduct(int $productId, array $lines, ?string $sizeCode = null): self
    {
        $normalized = [];
        foreach ($lines as $line) {
            if (! $line instanceof TechCardLine) {
                throw new \InvalidArgumentException('Строка техкарты должна быть TechCardLine.');
            }
            $normalized[] = $line;
        }

        $code = $sizeCode !== null ? trim($sizeCode) : null;

        return new self($productId, $code === '' ? null : $code, $normalized);
    }

    public function productId(): int
    {
        return $this->productId;
    }

    public function sizeCode(): ?string
    {
        return $this->sizeCode;
    }

    /**
     * @return list<TechCardLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }
}
