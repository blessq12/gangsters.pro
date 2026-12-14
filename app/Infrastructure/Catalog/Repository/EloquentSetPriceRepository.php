<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\SetPrice;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Infrastructure\Catalog\Mapper\SetPriceMapper;
use App\Infrastructure\Catalog\Model\SetPriceModel;

final class EloquentSetPriceRepository implements SetPriceRepository
{
    public function __construct(
        private readonly SetPriceMapper $mapper,
    ) {}

    public function find(int $setId): ?SetPrice
    {
        $row = SetPriceModel::query()->where('set_id', $setId)->first();

        return $row instanceof SetPriceModel ? $this->mapper->toDomain($row) : null;
    }

    public function findBySetIds(array $setIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $setIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (SetPriceModel::query()->whereIn('set_id', $ids)->get() as $row) {
            $price = $this->mapper->toDomain($row);
            $out[$price->setId()] = $price;
        }

        return $out;
    }

    public function listAll(): array
    {
        return SetPriceModel::query()
            ->orderBy('set_id')
            ->get()
            ->map(fn (SetPriceModel $row) => $this->mapper->toDomain($row))
            ->all();
    }

    public function listAvailable(): array
    {
        return SetPriceModel::query()
            ->where('is_available', true)
            ->orderBy('set_id')
            ->get()
            ->map(fn (SetPriceModel $row) => $this->mapper->toDomain($row))
            ->all();
    }

    public function save(SetPrice $price): void
    {
        SetPriceModel::query()->updateOrCreate(
            ['set_id' => $price->setId()],
            [
                'is_available' => $price->isAvailable(),
                'price_kopecks' => $price->priceKopecks(),
            ],
        );
    }

    public function delete(int $setId): void
    {
        SetPriceModel::query()->where('set_id', $setId)->delete();
    }
}
