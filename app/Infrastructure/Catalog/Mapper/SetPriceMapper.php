<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\SetPrice;
use App\Infrastructure\Catalog\Model\SetPriceModel;

final class SetPriceMapper
{
    public function toDomain(SetPriceModel $row): SetPrice
    {
        return new SetPrice(
            setId: (int) $row->set_id,
            isAvailable: (bool) $row->is_available,
            priceKopecks: (int) $row->price_kopecks,
            id: (int) $row->id,
        );
    }
}
