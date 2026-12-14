<?php

namespace App\Infrastructure\DataClone;

use App\Domain\Supporting\Catalog\ProductFlagCodes;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * PRD_* → Catalog (CAT_items/categories/sets/prices/entries).
 * meta_counts_as_roll → is_roll; товары категорий is_addon/is_accompanying → флаги пулов.
 */
final class CatalogDataCloner
{
    /**
     * @return array{
     *     products: int,
     *     images: int,
     *     menu_items: int,
     *     categories: int,
     *     category_items: int,
     *     sets: int,
     *     set_lines: int
     * }
     */
    public function clone(Connection $source, int $branchId): array
    {
        $products = $source->table('PRD_products')->orderBy('id')->get();
        $images = $source->table('PRD_product_images')->orderBy('id')->get();
        $categories = $source->table('PRD_categories')->orderBy('id')->get();
        $categoryProduct = $source->table('PRD_category_product')->orderBy('id')->get();
        $setLines = $source->table('PRD_product_set_lines')->orderBy('id')->get();
        $tags = $source->table('PRD_tags')->orderBy('id')->get();
        $productTags = $source->table('PRD_product_tag')->orderBy('id')->get();

        $kindById = [];
        foreach ($products as $product) {
            $kindById[(int) $product->id] = (string) $product->catalog_kind;
        }

        $stats = [
            'products' => 0,
            'images' => 0,
            'menu_items' => 0,
            'categories' => 0,
            'category_items' => 0,
            'sets' => 0,
            'set_lines' => 0,
        ];

        DB::transaction(function () use (
            $products,
            $images,
            $categories,
            $categoryProduct,
            $setLines,
            $tags,
            $productTags,
            $kindById,
            $branchId,
            &$stats,
        ): void {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            DB::table('CAT_category_entries')->delete();
            DB::table('CAT_set_prices')->delete();
            DB::table('CAT_item_prices')->delete();
            DB::table('CAT_set_lines')->delete();
            DB::table('CAT_sets')->delete();
            DB::table('CAT_categories')->delete();
            DB::table('CAT_tech_card_lines')->delete();
            DB::table('CAT_tech_cards')->delete();
            DB::table('CAT_item_images')->delete();
            DB::table('CAT_items')->delete();

            $rollProductIds = [];
            /** @var array<int, string> $poolTagByCategoryId */
            $poolTagByCategoryId = [];
            /** @var array<string, list<int>> $poolProductIds */
            $poolProductIds = [];

            foreach ($products as $product) {
                $id = (int) $product->id;
                $kind = (string) $product->catalog_kind;

                if ($kind === 'set') {
                    DB::table('CAT_sets')->insert([
                        'id' => $id,
                        'name' => (string) $product->name,
                        'slug' => (string) $product->slug,
                        'description' => $product->description,
                        'status' => (string) $product->status,
                        'created_at' => $product->created_at,
                        'updated_at' => $product->updated_at,
                    ]);
                    DB::table('CAT_set_prices')->insert([
                        'set_id' => $id,
                        'is_available' => (string) $product->status === 'active',
                        'price_kopecks' => $this->rublesToKopecks($product->price),
                        'created_at' => $product->created_at,
                        'updated_at' => $product->updated_at,
                    ]);
                    $stats['sets']++;

                    continue;
                }

                DB::table('CAT_items')->insert([
                    'id' => $id,
                    'name' => (string) $product->name,
                    'slug' => (string) $product->slug,
                    'sku' => $product->sku,
                    'description' => $product->description,
                    'status' => (string) $product->status,
                    'weight' => $product->weight !== null ? (int) $product->weight : null,
                    'nutrition' => json_encode([
                        'calories' => (float) $product->calories,
                        'proteins' => (float) $product->proteins,
                        'fats' => (float) $product->fats,
                        'carbs' => (float) $product->carbs,
                        'basis' => (string) $product->nutrition_basis,
                    ], JSON_UNESCAPED_UNICODE),
                    'ingredients' => $this->jsonOrNull($product->ingredients),
                    'is_roll' => (bool) $product->meta_counts_as_roll,
                    'archived_at' => $product->archived_at,
                    'created_at' => $product->created_at,
                    'updated_at' => $product->updated_at,
                ]);
                $stats['products']++;
                if ((bool) $product->meta_counts_as_roll) {
                    $rollProductIds[] = $id;
                }

                if ($product->price !== null) {
                    DB::table('CAT_item_prices')->insert([
                        'product_id' => $id,
                        'size_code' => null,
                        'is_available' => (string) $product->status === 'active',
                        'price_kopecks' => $this->rublesToKopecks($product->price),
                        'created_at' => $product->created_at,
                        'updated_at' => $product->updated_at,
                    ]);
                    $stats['menu_items']++;
                }
            }

            foreach ($images as $image) {
                $productId = (int) $image->product_id;
                if (($kindById[$productId] ?? null) !== 'product') {
                    continue;
                }

                $focus = null;
                if ($image->focus_x !== null || $image->focus_y !== null) {
                    $focus = json_encode([
                        'x' => $image->focus_x !== null ? (float) $image->focus_x : null,
                        'y' => $image->focus_y !== null ? (float) $image->focus_y : null,
                    ]);
                }

                DB::table('CAT_item_images')->insert([
                    'id' => (int) $image->id,
                    'item_id' => $productId,
                    'path' => (string) $image->path,
                    'disk' => (string) ($image->disk ?: 'public'),
                    'sort_order' => (int) $image->sort_order,
                    'focus' => $focus,
                    'created_at' => $image->created_at,
                    'updated_at' => $image->updated_at,
                ]);
                $stats['images']++;
            }

            foreach ($categories as $category) {
                if ((bool) $category->is_accompanying) {
                    $poolTagByCategoryId[(int) $category->id] = ProductFlagCodes::ACCOMPANYING;
                } elseif ((bool) $category->is_addon) {
                    $poolTagByCategoryId[(int) $category->id] = ProductFlagCodes::COMPLEMENT;
                }

                DB::table('CAT_categories')->insert([
                    'id' => (int) $category->id,
                    'name' => (string) $category->name,
                    'slug' => (string) $category->slug,
                    'is_active' => (bool) $category->is_active,
                    'is_on_vitrine' => (bool) $category->is_active,
                    'sort_order' => (int) $category->sort_order,
                    'created_at' => $category->created_at,
                    'updated_at' => $category->updated_at,
                ]);
                $stats['categories']++;
            }

            foreach ($categoryProduct as $link) {
                $productId = (int) $link->product_id;
                $kind = $kindById[$productId] ?? null;
                if ($kind === null) {
                    continue;
                }

                DB::table('CAT_category_entries')->insert([
                    'category_id' => (int) $link->category_id,
                    'entry_kind' => $kind === 'set' ? 'set' : 'product',
                    'entry_id' => $productId,
                    'sort_order' => (int) $link->sort_order,
                ]);
                $stats['category_items']++;
                $poolTag = $poolTagByCategoryId[(int) $link->category_id] ?? null;
                if ($kind === 'product' && $poolTag !== null) {
                    $poolProductIds[$poolTag][] = $productId;
                }
            }

            foreach ($setLines as $line) {
                $setId = (int) $line->set_id;
                $catalogItemId = (int) $line->product_id;
                if (($kindById[$setId] ?? null) !== 'set') {
                    continue;
                }
                if (($kindById[$catalogItemId] ?? null) !== 'product') {
                    continue;
                }

                DB::table('CAT_set_lines')->insert([
                    'set_id' => $setId,
                    'product_id' => $catalogItemId,
                    'quantity' => (int) $line->quantity,
                ]);
                $stats['set_lines']++;
            }

            foreach ($poolProductIds as $poolCode => $productIds) {
                $this->setProductFlagForIds($poolCode, $productIds);
            }

            $codeByTagId = [];
            foreach ($tags as $tag) {
                $codeByTagId[(int) $tag->id] = (string) $tag->code;
            }

            /** @var array<string, list<int>> $productIdsByCode */
            $productIdsByCode = [];
            foreach ($productTags as $link) {
                $productId = (int) $link->product_id;
                if (($kindById[$productId] ?? null) !== 'product') {
                    continue;
                }
                $code = $codeByTagId[(int) $link->tag_id] ?? '';
                if ($code === '') {
                    continue;
                }
                $productIdsByCode[$code][] = $productId;
            }
            foreach ($productIdsByCode as $code => $productIds) {
                $this->setProductFlagForIds($code, $productIds);
            }

            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        });

        return $stats;
    }

    /**
     * @param  list<int>  $productIds
     */
    private function setProductFlagForIds(string $code, array $productIds): void
    {
        $column = ProductFlagCodes::column($code);
        if ($column === null) {
            return;
        }

        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $productIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            return;
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('CAT_items')->whereIn('id', $chunk)->update([$column => true]);
        }
    }

    private function rublesToKopecks(mixed $rubles): int
    {
        if ($rubles === null) {
            return 0;
        }

        return (int) $rubles * 100;
    }

    private function jsonOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            return $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }
}
