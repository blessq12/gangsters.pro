<?php

namespace Database\Seeders;

use App\Domain\Supporting\Catalog\SystemTagCodes;
use App\Infrastructure\Catalog\Support\SystemCatalogTags;
use Database\Seeders\Concerns\LoadsSeederJson;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Справочник Catalog + Menu projection филиала из снапшота branch_menu.json.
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
            DB::table('CMP_branch_entry_tag_assigns')->delete();
            DB::table('CMP_branch_category_entries')->delete();
            DB::table('CMP_branch_set_offers')->delete();
            DB::table('CMP_branch_category_placements')->delete();
            DB::table('CAT_set_lines')->delete();
            DB::table('CAT_sets')->delete();
            DB::table('CAT_tags')->whereNotIn('code', SystemTagCodes::all())->delete();
            DB::table('CAT_categories')->delete();
            $systemTagIds = SystemCatalogTags::ensure();
            DB::table('CMP_branch_menu_items')->delete();

            foreach ($menuItems as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $catalogItemId = (int) $row['catalog_item_id'];
                if (! isset($catalogIdSet[$catalogItemId])) {
                    continue;
                }
                DB::table('CMP_branch_menu_items')->insert([
                    'id' => (int) $row['id'],
                    'branch_id' => (int) $row['branch_id'],
                    'catalog_item_id' => $catalogItemId,
                    'is_available' => (bool) ($row['is_available'] ?? true),
                    'price_kopecks' => (int) $row['price_kopecks'],
                    'created_at' => $row['created_at'] ?? now(),
                    'updated_at' => $row['updated_at'] ?? now(),
                ]);
            }

            /** @var array<string, int> $setIdBySlug */
            $setIdBySlug = [];
            /** @var array<int, int> $legacySetToGlobal */
            $legacySetToGlobal = [];

            foreach ($sets as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $legacyId = (int) $row['id'];
                $branchId = (int) $row['branch_id'];
                $slug = (string) $row['slug'];

                if (! isset($setIdBySlug[$slug])) {
                    DB::table('CAT_sets')->insert([
                        'id' => $legacyId,
                        'name' => (string) $row['name'],
                        'slug' => $slug,
                        'description' => $row['description'] ?? null,
                        'status' => (string) ($row['status'] ?? 'active'),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ]);
                    $setIdBySlug[$slug] = $legacyId;
                }

                $globalId = $setIdBySlug[$slug];
                $legacySetToGlobal[$legacyId] = $globalId;

                DB::table('CMP_branch_set_offers')->updateOrInsert(
                    [
                        'branch_id' => $branchId,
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

            /** @var array<string, int> $categoryIdBySlug */
            $categoryIdBySlug = [];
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
                $slug = (string) $row['slug'];
                $poolTag = $this->poolTagFromFlags(
                    (bool) ($row['is_accompanying'] ?? false),
                    (bool) ($row['is_complement'] ?? false),
                    (bool) ($row['is_gift'] ?? false),
                );
                if ($poolTag !== null) {
                    $poolTagByLegacyCategory[$legacyId] = $poolTag;
                }

                if (! isset($categoryIdBySlug[$slug])) {
                    DB::table('CAT_categories')->insert([
                        'id' => $legacyId,
                        'name' => (string) $row['name'],
                        'slug' => $slug,
                        'is_active' => true,
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ]);
                    $categoryIdBySlug[$slug] = $legacyId;
                }

                $globalId = $categoryIdBySlug[$slug];
                $legacyCategoryToGlobal[$legacyId] = $globalId;
                $categoryBranch[$legacyId] = $branchId;

                DB::table('CMP_branch_category_placements')->updateOrInsert(
                    [
                        'branch_id' => $branchId,
                        'category_id' => $globalId,
                    ],
                    [
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                        'is_included' => (bool) ($row['is_active'] ?? true),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ],
                );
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

                DB::table('CMP_branch_category_entries')->updateOrInsert(
                    [
                        'branch_id' => $branchId,
                        'category_id' => $globalCategoryId,
                        'entry_kind' => $entryKind,
                        'entry_id' => $entryId,
                    ],
                    [
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                    ],
                );
            }

            foreach ($poolProductIds as $poolTag => $productIds) {
                SystemCatalogTags::assign($systemTagIds[$poolTag], $productIds);
            }

            /** @var array<string, int> $tagIdByCode */
            $tagIdByCode = [];
            /** @var array<int, int> $legacyTagToGlobal */
            $legacyTagToGlobal = [];
            /** @var array<int, int> $tagBranch */
            $tagBranch = [];

            foreach ($tags as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $legacyId = (int) $row['id'];
                $code = (string) $row['code'];
                $branchId = (int) $row['branch_id'];

                if (isset($systemTagIds[$code])) {
                    $tagIdByCode[$code] = $systemTagIds[$code];
                }
                if (! isset($tagIdByCode[$code])) {
                    $tagIdByCode[$code] = (int) DB::table('CAT_tags')->insertGetId([
                        'code' => $code,
                        'label' => (string) $row['label'],
                        'color' => (string) $row['color'],
                        'is_active' => (bool) ($row['is_active'] ?? true),
                        'sort_order' => (int) ($row['sort_order'] ?? 0),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => $row['updated_at'] ?? now(),
                    ]);
                }

                $globalId = $tagIdByCode[$code];
                $legacyTagToGlobal[$legacyId] = $globalId;
                $tagBranch[$legacyId] = $branchId;
            }

            foreach ($entryTags as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $legacyTagId = (int) $row['tag_id'];
                $globalTagId = $legacyTagToGlobal[$legacyTagId] ?? null;
                $branchId = $tagBranch[$legacyTagId] ?? null;
                if ($globalTagId === null || $branchId === null) {
                    continue;
                }

                $entryKind = (string) $row['entry_kind'];
                $entryId = (int) $row['entry_id'];
                if ($entryKind === 'product' && ! isset($catalogIdSet[$entryId])) {
                    continue;
                }
                if ($entryKind === 'set') {
                    $entryId = $legacySetToGlobal[$entryId] ?? $entryId;
                }

                DB::table('CMP_branch_entry_tag_assigns')->updateOrInsert(
                    [
                        'branch_id' => $branchId,
                        'tag_id' => $globalTagId,
                        'entry_kind' => $entryKind,
                        'entry_id' => $entryId,
                    ],
                    [],
                );
            }
        });
    }

    /**
     * Legacy-флаг категории снапшота → системный тег-пул её товаров (приоритет gift > complement > accompanying).
     */
    private function poolTagFromFlags(bool $accompanying, bool $complement, bool $gift): ?string
    {
        if ($gift) {
            return SystemTagCodes::GIFT_POOL;
        }
        if ($complement) {
            return SystemTagCodes::COMPLEMENT_POOL;
        }
        if ($accompanying) {
            return SystemTagCodes::ACCOMPANYING_POOL;
        }

        return null;
    }
}
