<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Infrastructure\Catalog\Model\CatalogProductTagModel;
use App\Infrastructure\Catalog\Model\TagModel;
use Illuminate\Support\Facades\DB;

final class EloquentProductTagRepository implements ProductTagRepository
{
    public function findTagIdsByProductId(int $productId): array
    {
        return CatalogProductTagModel::query()
            ->where('product_id', $productId)
            ->orderBy('tag_id')
            ->pluck('tag_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function findTagCodesByProductIds(array $productIds): array
    {
        $productIds = $this->normalizeIds($productIds);
        if ($productIds === []) {
            return [];
        }

        $rows = CatalogProductTagModel::query()
            ->join('CAT_tags', 'CAT_tags.id', '=', 'CAT_product_tags.tag_id')
            ->whereIn('CAT_product_tags.product_id', $productIds)
            ->orderBy('CAT_tags.sort_order')
            ->orderBy('CAT_tags.id')
            ->get(['CAT_product_tags.product_id', 'CAT_tags.code']);

        $codes = [];
        foreach ($rows as $row) {
            $codes[(int) $row->product_id][] = (string) $row->code;
        }

        return $codes;
    }

    public function findTagRowsByProductIds(array $productIds): array
    {
        $productIds = $this->normalizeIds($productIds);
        if ($productIds === []) {
            return [];
        }

        $rows = CatalogProductTagModel::query()
            ->join('CAT_tags', 'CAT_tags.id', '=', 'CAT_product_tags.tag_id')
            ->whereIn('CAT_product_tags.product_id', $productIds)
            ->orderBy('CAT_tags.sort_order')
            ->orderBy('CAT_tags.id')
            ->get([
                'CAT_product_tags.product_id',
                'CAT_tags.id as tag_id',
                'CAT_tags.code',
                'CAT_tags.label',
                'CAT_tags.color',
            ]);

        $out = [];
        foreach ($productIds as $productId) {
            $out[$productId] = [];
        }
        foreach ($rows as $row) {
            $out[(int) $row->product_id][] = [
                'id' => (int) $row->tag_id,
                'code' => (string) $row->code,
                'label' => (string) $row->label,
                'color' => (string) $row->color,
            ];
        }

        return $out;
    }

    public function listProductIdsByTagCode(string $tagCode): array
    {
        $tagId = TagModel::query()->where('code', trim($tagCode))->value('id');
        if ($tagId === null) {
            return [];
        }

        return CatalogProductTagModel::query()
            ->where('tag_id', (int) $tagId)
            ->orderBy('product_id')
            ->pluck('product_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function replaceForProduct(int $productId, array $tagIds): void
    {
        $tagIds = $this->normalizeIds($tagIds);
        if ($tagIds !== []) {
            $known = TagModel::query()->whereIn('id', $tagIds)->count();
            if ($known !== count($tagIds)) {
                throw new \InvalidArgumentException('Неизвестный тег товара.');
            }
        }

        DB::transaction(function () use ($productId, $tagIds): void {
            CatalogProductTagModel::query()->where('product_id', $productId)->delete();
            foreach ($tagIds as $tagId) {
                CatalogProductTagModel::query()->create([
                    'product_id' => $productId,
                    'tag_id' => $tagId,
                ]);
            }
        });
    }

    /**
     * @param  list<mixed>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $normalized[(int) $id] = (int) $id;
            }
        }

        return array_values($normalized);
    }
}
