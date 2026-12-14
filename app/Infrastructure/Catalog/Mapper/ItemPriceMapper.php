<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Infrastructure\Catalog\Model\ItemPriceModel;

final class ItemPriceMapper
{
    public function toDomain(ItemPriceModel $row): ItemPrice
    {
        return new ItemPrice(
            productId: (int) $row->product_id,
            isAvailable: (bool) $row->is_available,
            priceKopecks: (int) $row->price_kopecks,
            id: (int) $row->id,
            sizeCode: $row->size_code !== null ? (string) $row->size_code : null,
        );
    }
}
