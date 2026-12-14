<?php

namespace Database\Seeders;

use App\Domain\Supporting\Catalog\ProductFlagCodes;
use Database\Seeders\Concerns\LoadsSeederJson;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Справочник Catalog (цены/витрина/entries) из снапшота branch_menu.json.
 */
class BranchMenuSeeder extends Seeder
{
    use LoadsSeederJson;

    public function run(): void
    {
        $payload = $this->loadSeederJson('branch_menu.json');
        $categories = is_array($payload['categories'] ?? null) ? $payload['categories'] : [];
        $categoryItems = is_array($payload['category_items'] ?? null) ? $payload['category_items'] : [];
        $menuItems = is_array($payload['menu_items'] ?? null) ? $payload['menu_items'] : [];
        $tags = is_array($payload['tags'] ?? null) ? $payload['tags'] : [];
        $entryTags = is_array($payload['entry_tags'] ?? null) ? $payload['entry_tags'] : [];
        $sets = is_array($payload['sets'] ?? null) ? $payload['sets'] : [];
        $setLines = is_array($payload['set_lines'] ?? null) ? $payload['set_lines'] : [];

        if ($menuItems === [] || $categories === []) {
            throw new RuntimeException('branch_menu.json: нет меню или категорий.');
        }

        $catalogIds = DB::table('CAT_items')->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $catalogIdSet = array_fill_keys($catalogIds, true);

        DB::transaction(function () use (
            $categories,
            $categoryItems,
            $menuItems,
            $tags,
            $entryTags,
            $sets,
            $setLines,
            $catalogIdSet,
        ): void {
            DB::table('CAT_category_entries')->delete();
            DB::table('CAT_set_prices')->delete();
            DB::table('CAT_item_prices')->delete();
            DB::table('CAT_set_lines')->delete();
            DB::table('CAT_sets')->delete();
            DB::table('CAT_categories')->delete();

            foreach ($menuItems as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $catalogItemId = (int) $row['catalog_item_id'];
                if (! isset($catalogIdSet[$catalogItemId])) {
                    continue;
                }
                DB::table('CAT_item_prices')->insert([
                    'id' => (int) $row['id'],
                    'product_id' => $catalogItemId,
                    'size_code' => isset($row['size_code']) && trim((string) $row['size_code']) !== ''
                        ? trim((string) $row['size_code'])
                        : null,
                    'is_available' => (bool) ($row['is_available'] ?? true),
                    'price_kopecks' => (int) $row['price_kopecks'],
                    'created_at' => $row['created_at'] ?? now(),
                    'updated_at' => $row['updated_at'] ?? now(),
                ]);
            }

            /** @var array<int, int> $setIdByLegacyId */
            $setIdByLegacyId = [];
            /** @var array<string, int> $setIdByName */
            $setIdByName = [];
            /** @var array<int, int> $legacySetToGlobal */
            $legacySetToGlobal = [];

            foreach ($sets as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $legacyId = (int) $row['id'];
                $name = trim((string) $row['name']);

                if (isset($setIdByLegacyId[$legacyId])) {
                    $globalId = $setIdByLegacyId[$legacyId];
                } elseif (isset($setIdByName[$name])) {
                    $globalId = $setIdByName[$name];
                } else {
                    DB::table('CAT_sets')->insert([
                        'id' => $legacyId,
                        'name' => $name,
                        'description' => $row['description'] ?? null,
                        'status' => (string) ($row['status'] ?? 'active'),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ]);
                    $globalId = $legacyId;
                    $setIdByLegacyId[$legacyId] = $globalId;
                    $setIdByName[$name] = $globalId;
                }

                $legacySetToGlobal[$legacyId] = $globalId;

                DB::table('CAT_set_prices')->updateOrInsert(
                    [
                        'set_id' => $globalId,
                    ],
                    [
                        'is_available' => (bool) ($row['is_available'] ?? true),
                        'price_kopecks' => (int) ($row['price_kopecks'] ?? 0),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ],
                );
            }

            /** @var array<int, array<int, int>> $linesBySet */
            $linesBySet = [];
            foreach ($setLines as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $legacySetId = (int) $row['set_id'];
                $globalSetId = $legacySetToGlobal[$legacySetId] ?? null;
                $catalogItemId = (int) $row['catalog_item_id'];
                if ($globalSetId === null || ! isset($catalogIdSet[$catalogItemId])) {
                    continue;
                }
                $qty = (int) $row['quantity'];
                $linesBySet[$globalSetId][$catalogItemId] = ($linesBySet[$globalSetId][$catalogItemId] ?? 0) + $qty;
            }

            foreach ($linesBySet as $setId => $products) {
                foreach ($products as $productId => $quantity) {
                    DB::table('CAT_set_lines')->updateOrInsert(
                        [
                            'set_id' => $setId,
                            'product_id' => $productId,
                        ],
                        [
                            'quantity' => $quantity,
                        ],
                    );
                }
            }

            /** @var array<int, int> $categoryIdByLegacyId */
            $categoryIdByLegacyId = [];
            /** @var array<string, int> $categoryIdByName */
            $categoryIdByName = [];
            /** @var array<int, int> $legacyCategoryToGlobal */
            $legacyCategoryToGlobal = [];
            /** @var array<int, int> $categoryBranch */
            $categoryBranch = [];
            /** @var array<int, string> $poolTagByLegacyCategory */
            $poolTagByLegacyCategory = [];

            foreach ($categories as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $legacyId = (int) $row['id'];
                $branchId = (int) $row['branch_id'];
                $name = trim((string) $row['name']);
                $poolTag = $this->poolTagFromFlags(
                    (bool) ($row['is_accompanying'] ?? false),
                    (bool) ($row['is_complement'] ?? false),
                    (bool) ($row['is_gift'] ?? false),
                );
                if ($poolTag !== null) {
                    $poolTagByLegacyCategory[$legacyId] = $poolTag;
                }

                if (isset($categoryIdByLegacyId[$legacyId])) {
                    $globalId = $categoryIdByLegacyId[$legacyId];
                } elseif (isset($categoryIdByName[$name])) {
                    $globalId = $categoryIdByName[$name];
                    DB::table('CAT_categories')->where('id', $globalId)->update([
                        'is_on_vitrine' => (bool) ($row['is_active'] ?? true),
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ]);
                } else {
                    DB::table('CAT_categories')->insert([
                        'id' => $legacyId,
                        'name' => $name,
                        'is_active' => true,
                        'is_on_vitrine' => (bool) ($row['is_active'] ?? true),
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ]);
                    $globalId = $legacyId;
                    $categoryIdByLegacyId[$legacyId] = $globalId;
                    $categoryIdByName[$name] = $globalId;
                }

                $legacyCategoryToGlobal[$legacyId] = $globalId;
                $categoryBranch[$legacyId] = $branchId;
            }

            /** @var array<string, list<int>> $poolProductIds */
            $poolProductIds = [];

            foreach ($categoryItems as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $legacyCategoryId = (int) $row['category_id'];
                $globalCategoryId = $legacyCategoryToGlobal[$legacyCategoryId] ?? null;
                $branchId = $categoryBranch[$legacyCategoryId] ?? null;
                if ($globalCategoryId === null || $branchId === null) {
                    continue;
                }

                $entryKind = (string) $row['entry_kind'];
                $entryId = (int) $row['entry_id'];
                if ($entryKind === 'product' && ! isset($catalogIdSet[$entryId])) {
                    continue;
                }
                if ($entryKind === 'product' && isset($poolTagByLegacyCategory[$legacyCategoryId])) {
                    $poolProductIds[$poolTagByLegacyCategory[$legacyCategoryId]][] = $entryId;
                }
                if ($entryKind === 'set') {
                    $entryId = $legacySetToGlobal[$entryId] ?? $entryId;
                }

                DB::table('CAT_category_entries')->updateOrInsert(
                    [
                        'category_id' => $globalCategoryId,
                        'entry_kind' => $entryKind,
                        'entry_id' => $entryId,
                    ],
                    [
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                    ],
                );

                $onVitrine = (bool) DB::table('CAT_categories')->where('id', $globalCategoryId)->value('is_on_vitrine');
                if ($onVitrine) {
                    if ($entryKind === 'product') {
                        DB::table('CAT_items')->where('id', $entryId)->update(['is_on_vitrine' => true]);
                    } else {
                        DB::table('CAT_sets')->where('id', $entryId)->update(['is_on_vitrine' => true]);
                    }
                }
            }

            foreach ($poolProductIds as $poolCode => $productIds) {
                $this->setProductFlagForIds($poolCode, $productIds);
            }

            $codeByLegacyTagId = [];
            foreach ($tags as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $codeByLegacyTagId[(int) $row['id']] = (string) $row['code'];
            }

            foreach ($entryTags as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $code = $codeByLegacyTagId[(int) $row['tag_id']] ?? '';
                if ($code === '') {
                    continue;
                }

                $entryKind = (string) $row['entry_kind'];
                $entryId = (int) $row['entry_id'];
                if ($entryKind === 'product') {
                    if (! isset($catalogIdSet[$entryId])) {
                        continue;
                    }
                    $this->setProductFlagForIds($code, [$entryId]);
                }
            }
        });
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

    /**
     * Legacy-флаг категории снапшота → системный тег-пул её товаров (приоритет gift > complement > accompanying).
     */
    private function poolTagFromFlags(bool $accompanying, bool $complement, bool $gift): ?string
    {
        if ($gift) {
            return ProductFlagCodes::GIFT;
        }
        if ($complement) {
            return ProductFlagCodes::COMPLEMENT;
        }
        if ($accompanying) {
            return ProductFlagCodes::ACCOMPANYING;
        }

        return null;
    }
}
