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

    public function listRelatedIdsByFromProductIds(array $fromProductIds): array
    {
        $normalized = [];
        foreach ($fromProductIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }
        $fromProductIds = array_values($normalized);
        if ($fromProductIds === []) {
            return [];
        }

        $rows = ProductRelationModel::query()
            ->whereIn('from_product_id', $fromProductIds)
            ->orderBy('from_product_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['from_product_id', 'to_product_id']);

        $result = [];
        foreach ($fromProductIds as $fromId) {
            $result[$fromId] = [];
        }
        foreach ($rows as $row) {
            if (! $row instanceof ProductRelationModel) {
                continue;
            }
            $fromId = (int) $row->from_product_id;
            $result[$fromId][] = (int) $row->to_product_id;
        }

        return $result;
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
