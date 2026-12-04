<?php

namespace App\Application\Menu\DTO;

/**
 * Входные данные upsert позиции меню филиала. Цена — в копейках.
 * size_code: null = товар без сетки; иначе offer на конкретный размер.
 */
final readonly class SaveBranchMenuItemDto
{
    public function __construct(
        public int $branchId,
        public int $catalogItemId,
        public bool $isAvailable,
        public int $priceKopecks,
        public ?string $sizeCode = null,
    ) {}
}
