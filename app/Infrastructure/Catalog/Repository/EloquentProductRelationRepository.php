<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Repository\ProductRelationRepository;
use App\Infrastructure\Catalog\Model\ProductRelationModel;
use Illuminate\Support\Facades\DB;

final class EloquentProductRelationRepository implements ProductRelationRepository
{
    public function listRelatedIds(int $fromProductId): array
    {
        return ProductRelationModel::query()
            ->where('from_product_id', $fromProductId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('to_product_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function replaceForProduct(int $fromProductId, array $toProductIds): void
    {
        $ids = [];
        foreach ($toProductIds as $id) {
            $id = (int) $id;
            if ($id > 0 && $id !== $fromProductId) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);

        DB::transaction(function () use ($fromProductId, $ids): void {
            ProductRelationModel::query()->where('from_product_id', $fromProductId)->delete();
            foreach ($ids as $index => $toId) {
                ProductRelationModel::query()->create([
                    'from_product_id' => $fromProductId,
                    'to_product_id' => $toId,
                    'sort_order' => $index,
                ]);
            }
        });
    }

    public function deleteByProduct(int $productId): void
    {
        ProductRelationModel::query()
            ->where('from_product_id', $productId)
            ->orWhere('to_product_id', $productId)
            ->delete();
    }
}
