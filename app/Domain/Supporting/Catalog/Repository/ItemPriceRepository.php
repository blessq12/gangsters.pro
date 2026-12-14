<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\ItemPrice;

interface ItemPriceRepository
{
    /**
     * @return list<ItemPrice>
     */
    public function listAll(): array;

    /**
     * @return list<ItemPrice>
     */
    public function listAvailable(): array;

    /**
     * @return list<ItemPrice>
     */
    public function listByProduct(int $productId): array;

    public function findOffer(int $productId, ?string $sizeCode): ?ItemPrice;

    public function upsert(ItemPrice $item): ItemPrice;

    public function delete(int $productId, ?string $sizeCode = null): void;
}
