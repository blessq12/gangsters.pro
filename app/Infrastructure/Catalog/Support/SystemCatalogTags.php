<?php

namespace App\Infrastructure\Catalog\Support;

use App\Domain\Supporting\Catalog\SystemTagCodes;
use Illuminate\Support\Facades\DB;

/**
 * Upsert системных тегов словаря и назначение их товарам (миграции, сидеры, клон данных).
 */
final class SystemCatalogTags
{
    /**
     * @return array<string, int> code → tag id
     */
    public static function ensure(): array
    {
        $ids = [];
        foreach (SystemTagCodes::definitions() as $code => $definition) {
            $existingId = DB::table('CAT_tags')->where('code', $code)->value('id');
            if ($existingId !== null) {
                $ids[$code] = (int) $existingId;

                continue;
            }

            $ids[$code] = (int) DB::table('CAT_tags')->insertGetId([
                'code' => $code,
                'label' => $definition['label'],
                'color' => $definition['color'],
                'is_active' => true,
                'sort_order' => $definition['sort_order'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $productIds
     */
    public static function assign(int $tagId, array $productIds): void
    {
        $rows = [];
        foreach (array_unique($productIds) as $productId) {
            $productId = (int) $productId;
            if ($productId > 0) {
                $rows[] = ['product_id' => $productId, 'tag_id' => $tagId];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('CAT_product_tags')->insertOrIgnore($chunk);
        }
    }
}
