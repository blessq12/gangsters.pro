<?php

namespace App\Application\Catalog\DTO;

/**
 * Точечное обновление активности Product (status active|archived).
 */
final readonly class UpdateProductActiveDto
{
    public function __construct(
        public int $productId,
        public bool $isActive,
    ) {}
}
