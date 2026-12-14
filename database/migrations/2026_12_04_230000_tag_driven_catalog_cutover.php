<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cutover: флаги товара (is_roll/is_hot) и роли категорий → системные теги товара.
 * После миграции источник истины — CAT_product_tags.
 */
return new class extends Migration
{
    private const TAG_ROLL = 'roll';

    private const TAG_HOT = 'hot';

    private const TAG_COMPLEMENT_POOL = 'complement_pool';

    private const TAG_GIFT_POOL = 'gift_pool';

    private const TAG_ACCOMPANYING_POOL = 'accompanying_pool';

    /** @var array<string, string> роль категории → тег пула */
    private const ROLE_TO_POOL = [
        'complement' => self::TAG_COMPLEMENT_POOL,
        'gift' => self::TAG_GIFT_POOL,
        'accompanying' => self::TAG_ACCOMPANYING_POOL,
    ];

    public function up(): void
    {
        if (! Schema::hasTable('CAT_product_tags')) {
            Schema::create('CAT_product_tags', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('tag_id');

                $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
                $table->foreign('tag_id')->references('id')->on('CAT_tags')->cascadeOnDelete();
                $table->unique(['product_id', 'tag_id'], 'cat_product_tags_product_tag_uq');
                $table->index('tag_id');
            });
        }

        $tagIds = $this->ensureSystemTags();

        if (Schema::hasColumn('CAT_items', 'is_roll')) {
            $this->assignProductTag(
                $tagIds[self::TAG_ROLL],
                $this->pluckIds(DB::table('CAT_items')->where('is_roll', true)),
            );
        }
        if (Schema::hasColumn('CAT_items', 'is_hot')) {
            $this->assignProductTag(
                $tagIds[self::TAG_HOT],
                $this->pluckIds(DB::table('CAT_items')->where('is_hot', true)),
            );
        }

        if (Schema::hasColumn('CAT_categories', 'role')) {
            foreach (self::ROLE_TO_POOL as $role => $poolCode) {
                $categoryIds = $this->pluckIds(DB::table('CAT_categories')->where('role', $role));
                if ($categoryIds === []) {
                    continue;
                }
                $productIds = DB::table('CMP_branch_category_entries')
                    ->where('entry_kind', 'product')
                    ->whereIn('category_id', $categoryIds)
                    ->whereIn('entry_id', DB::table('CAT_items')->select('id'))
                    ->distinct()
                    ->pluck('entry_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();
                $this->assignProductTag($tagIds[$poolCode], $productIds);
            }
        }

        $this->rewriteCommercialRules(toTags: true);

        if (Schema::hasColumn('CAT_items', 'is_roll') || Schema::hasColumn('CAT_items', 'is_hot')) {
            Schema::table('CAT_items', function (Blueprint $table): void {
                $columns = array_values(array_filter(
                    ['is_roll', 'is_hot'],
                    static fn (string $column): bool => Schema::hasColumn('CAT_items', $column),
                ));
                $table->dropColumn($columns);
            });
        }

        if (Schema::hasColumn('CAT_categories', 'role')) {
            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->dropColumn('role');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('CAT_items', 'is_roll')) {
            Schema::table('CAT_items', function (Blueprint $table): void {
                $table->boolean('is_roll')->default(false)->after('status');
                $table->boolean('is_hot')->default(false)->after('is_roll');
            });
        }
        if (! Schema::hasColumn('CAT_categories', 'role')) {
            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->string('role', 32)->nullable()->after('is_active');
            });
        }

        if (Schema::hasTable('CAT_product_tags')) {
            DB::table('CAT_items')
                ->whereIn('id', $this->productIdsWithTag(self::TAG_ROLL))
                ->update(['is_roll' => true]);
            DB::table('CAT_items')
                ->whereIn('id', $this->productIdsWithTag(self::TAG_HOT))
                ->update(['is_hot' => true]);
        }

        $this->rewriteCommercialRules(toTags: false);

        Schema::dropIfExists('CAT_product_tags');
    }

    private function rewriteCommercialRules(bool $toTags): void
    {
        if (! Schema::hasTable('ORD_branch_commercial_rules')) {
            return;
        }

        foreach (DB::table('ORD_branch_commercial_rules')->get() as $row) {
            $complement = $this->decode($row->complement_set_benefit);
            $giftRules = $this->decode($row->gift_rules);

            if ($toTags) {
                $units = (int) ($complement['units_per_set'] ?? $complement['rolls_per_set'] ?? 1);
                unset($complement['rolls_per_set']);
                $complement['trigger_tag'] = (string) ($complement['trigger_tag'] ?? self::TAG_ROLL);
                $complement['units_per_set'] = max(1, $units);
                $complement['offer_tag'] = (string) ($complement['offer_tag'] ?? self::TAG_COMPLEMENT_POOL);
            } else {
                $units = (int) ($complement['units_per_set'] ?? $complement['rolls_per_set'] ?? 1);
                unset($complement['trigger_tag'], $complement['units_per_set'], $complement['offer_tag']);
                $complement['rolls_per_set'] = max(1, $units);
            }

            $nextGiftRules = [];
            foreach ($giftRules as $rule) {
                if (! is_array($rule)) {
                    continue;
                }
                if ($toTags) {
                    $rule['offer_tag'] = (string) ($rule['offer_tag'] ?? self::TAG_GIFT_POOL);
                } else {
                    unset($rule['offer_tag']);
                }
                $nextGiftRules[] = $rule;
            }

            DB::table('ORD_branch_commercial_rules')
                ->where('id', $row->id)
                ->update([
                    'complement_set_benefit' => json_encode($complement, JSON_UNESCAPED_UNICODE),
                    'gift_rules' => json_encode($nextGiftRules, JSON_UNESCAPED_UNICODE),
                ]);
        }
    }

    /**
     * @return array<mixed>
     */
    private function decode(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return list<int>
     */
    private function productIdsWithTag(string $code): array
    {
        return DB::table('CAT_product_tags as pt')
            ->join('CAT_tags as t', 't.id', '=', 'pt.tag_id')
            ->where('t.code', $code)
            ->pluck('pt.product_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<int>
     */
    private function pluckIds(\Illuminate\Database\Query\Builder $query): array
    {
        return $query->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function ensureSystemTags(): array
    {
        $definitions = [
            self::TAG_ROLL => ['label' => 'Ролл', 'color' => 'emerald', 'sort_order' => 10],
            self::TAG_HOT => ['label' => 'Горячее', 'color' => 'rose', 'sort_order' => 20],
            self::TAG_COMPLEMENT_POOL => ['label' => 'Доп. к заказу', 'color' => 'sky', 'sort_order' => 30],
            self::TAG_GIFT_POOL => ['label' => 'Подарок', 'color' => 'amber', 'sort_order' => 40],
            self::TAG_ACCOMPANYING_POOL => ['label' => 'Сопутствующее', 'color' => 'violet', 'sort_order' => 50],
        ];

        $ids = [];
        foreach ($definitions as $code => $definition) {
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
    private function assignProductTag(int $tagId, array $productIds): void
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
};
