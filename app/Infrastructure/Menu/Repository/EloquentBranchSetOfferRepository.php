<?php

namespace App\Infrastructure\Menu\Repository;

use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;
use App\Infrastructure\Menu\Model\BranchSetOfferModel;

final class EloquentBranchSetOfferRepository implements BranchSetOfferRepository
{
    public function find(int $branchId, int $setId): ?BranchSetOffer
    {
        $row = BranchSetOfferModel::query()
            ->where('branch_id', $branchId)
            ->where('set_id', $setId)
            ->first();

        return $row instanceof BranchSetOfferModel ? $this->toDomain($row) : null;
    }

    public function findByBranchAndSetIds(int $branchId, array $setIds): array
    {
        $setIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $setIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($setIds === []) {
            return [];
        }

        return BranchSetOfferModel::query()
            ->where('branch_id', $branchId)
            ->whereIn('set_id', $setIds)
            ->orderBy('set_id')
            ->get()
            ->map(fn (BranchSetOfferModel $row): BranchSetOffer => $this->toDomain($row))
            ->values()
            ->all();
    }

    public function listByBranch(int $branchId): array
    {
        return BranchSetOfferModel::query()
            ->where('branch_id', $branchId)
            ->orderBy('set_id')
            ->get()
            ->map(fn (BranchSetOfferModel $row): BranchSetOffer => $this->toDomain($row))
            ->values()
            ->all();
    }

    public function listAvailableByBranch(int $branchId): array
    {
        return BranchSetOfferModel::query()
            ->where('branch_id', $branchId)
            ->where('is_available', true)
            ->orderBy('set_id')
            ->get()
            ->map(fn (BranchSetOfferModel $row): BranchSetOffer => $this->toDomain($row))
            ->values()
            ->all();
    }

    public function save(BranchSetOffer $offer): void
    {
        BranchSetOfferModel::query()->updateOrCreate(
            [
                'branch_id' => $offer->branchId(),
                'set_id' => $offer->setId(),
            ],
            [
                'is_available' => $offer->isAvailable(),
                'price_kopecks' => $offer->priceKopecks(),
            ],
        );
    }

    public function delete(int $branchId, int $setId): void
    {
        BranchSetOfferModel::query()
            ->where('branch_id', $branchId)
            ->where('set_id', $setId)
            ->delete();
    }

    private function toDomain(BranchSetOfferModel $row): BranchSetOffer
    {
        return new BranchSetOffer(
            branchId: (int) $row->branch_id,
            setId: (int) $row->set_id,
            isAvailable: (bool) $row->is_available,
            priceKopecks: (int) $row->price_kopecks,
            id: (int) $row->id,
        );
    }
}
