<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Repository\ProductFilterTagRepository;
use App\Infrastructure\Catalog\Model\CatalogItemModel;
use App\Infrastructure\Catalog\Model\FilterTagModel;
use App\Infrastructure\Catalog\Model\ProductFilterTagModel;

final class EloquentProductFilterTagRepository implements ProductFilterTagRepository
{
    public function listTagIdsByProductId(int $productId): array
    {
        return array_values(array_map(
            static fn ($id): int => (int) $id,
            ProductFilterTagModel::query()
                ->where('product_id', $productId)
                ->orderBy('filter_tag_id')
                ->pluck('filter_tag_id')
                ->all(),
        ));
    }

    public function listTagIdsByProductIds(array $productIds): array
    {
        $normalized = [];
        foreach ($productIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }
        $productIds = array_values($normalized);
        if ($productIds === []) {
            return [];
        }

        $rows = ProductFilterTagModel::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->orderBy('filter_tag_id')
            ->get(['product_id', 'filter_tag_id']);

        $result = [];
        foreach ($productIds as $productId) {
            $result[$productId] = [];
        }
        foreach ($rows as $row) {
            if (! $row instanceof ProductFilterTagModel) {
                continue;
            }
            $productId = (int) $row->product_id;
            $result[$productId][] = (int) $row->filter_tag_id;
        }

        return $result;
    }

    public function replaceForProduct(int $productId, array $tagIds): void
    {
        if (! CatalogItemModel::query()->whereKey($productId)->exists()) {
            throw new \InvalidArgumentException('Товар каталога не найден.');
        }

        $unique = [];
        foreach ($tagIds as $raw) {
            $id = (int) $raw;
            if ($id > 0) {
                $unique[$id] = $id;
            }
        }
        $tagIds = array_values($unique);

        if ($tagIds !== []) {
            $existing = FilterTagModel::query()
                ->whereIn('id', $tagIds)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $missing = array_diff($tagIds, $existing);
            if ($missing !== []) {
                throw new \InvalidArgumentException(
                    'Тег не найден: '.implode(', ', array_map('strval', $missing)).'.',
                );
            }
        }

        ProductFilterTagModel::query()->where('product_id', $productId)->delete();
        foreach ($tagIds as $tagId) {
            ProductFilterTagModel::query()->create([
                'product_id' => $productId,
                'filter_tag_id' => $tagId,
            ]);
        }
    }
}
