<?php

namespace App\Application\Catalog\DTO;

/**
 * Точечное обновление флагов Product (без полного SaveProduct).
 */
final readonly class UpdateProductFlagsDto
{
    public function __construct(
        public int $productId,
        public bool $isRoll,
        public bool $isHot,
    ) {}
}
