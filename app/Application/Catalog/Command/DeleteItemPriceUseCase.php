<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;

final class DeleteItemPriceUseCase
{
    public function __construct(
        private readonly ItemPriceRepository $prices,
    ) {}

    public function execute(int $productId, ?string $sizeCode = null): void
    {
        $this->prices->delete($productId, $sizeCode);
    }
}
