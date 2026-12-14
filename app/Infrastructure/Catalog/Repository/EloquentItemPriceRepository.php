<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;
use App\Infrastructure\Catalog\Mapper\ItemPriceMapper;
use App\Infrastructure\Catalog\Model\ItemPriceModel;

final class EloquentItemPriceRepository implements ItemPriceRepository
{
    public function __construct(
        private readonly ItemPriceMapper $mapper,
    ) {}

    public function listAll(): array
    {
        return ItemPriceModel::query()
            ->orderBy('product_id')
            ->orderBy('size_code')
            ->get()
            ->map(fn (ItemPriceModel $row) => $this->mapper->toDomain($row))
            ->all();
    }

    public function listAvailable(): array
    {
        return ItemPriceModel::query()
            ->where('is_available', true)
            ->orderBy('product_id')
            ->orderBy('size_code')
            ->get()
            ->map(fn (ItemPriceModel $row) => $this->mapper->toDomain($row))
            ->all();
    }

    public function listByProduct(int $productId): array
    {
        return ItemPriceModel::query()
            ->where('product_id', $productId)
            ->orderBy('size_code')
            ->get()
            ->map(fn (ItemPriceModel $row) => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function findOffer(int $productId, ?string $sizeCode): ?ItemPrice
    {
        $query = ItemPriceModel::query()->where('product_id', $productId);
        $normalized = $sizeCode !== null ? trim($sizeCode) : null;
        if ($normalized === null || $normalized === '') {
            $query->whereNull('size_code');
        } else {
            $query->where('size_code', $normalized);
        }
        $row = $query->first();

        return $row instanceof ItemPriceModel ? $this->mapper->toDomain($row) : null;
    }

    public function upsert(ItemPrice $item): ItemPrice
    {
        $row = ItemPriceModel::query()->updateOrCreate(
            [
                'product_id' => $item->productId(),
                'size_code' => $item->sizeCode(),
            ],
            [
                'is_available' => $item->isAvailable(),
                'price_kopecks' => $item->priceKopecks(),
            ],
        );

        return $this->mapper->toDomain($row);
    }

    public function delete(int $productId, ?string $sizeCode = null): void
    {
        $query = ItemPriceModel::query()->where('product_id', $productId);
        if ($sizeCode !== null) {
            $normalized = trim($sizeCode);
            if ($normalized === '') {
                $query->whereNull('size_code');
            } else {
                $query->where('size_code', $normalized);
            }
        }
        $query->delete();
    }
}
