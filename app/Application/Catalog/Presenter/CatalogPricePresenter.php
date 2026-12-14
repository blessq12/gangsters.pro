<?php

namespace App\Application\Catalog\Presenter;

use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Entity\SetPrice;

final class CatalogPricePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function itemPrice(ItemPrice $item): array
    {
        return [
            'catalog_item_id' => $item->productId(),
            'size_code' => $item->sizeCode(),
            'is_available' => $item->isAvailable(),
            'price_kopecks' => $item->priceKopecks(),
            'price_rubles' => intdiv($item->priceKopecks(), 100),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function setPrice(SetPrice $price): array
    {
        return [
            'set_id' => $price->setId(),
            'is_available' => $price->isAvailable(),
            'price_kopecks' => $price->priceKopecks(),
            'price_rubles' => intdiv($price->priceKopecks(), 100),
        ];
    }
}
