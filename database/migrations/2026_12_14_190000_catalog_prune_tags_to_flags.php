<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Системные теги → флаги на CAT_items; is_on_vitrine на товар/набор; prune Tag dictionary.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('CAT_items')) {
            Schema::table('CAT_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('CAT_items', 'is_roll')) {
                    $table->boolean('is_roll')->default(false)->after('status');
                }
                if (! Schema::hasColumn('CAT_items', 'is_hot')) {
                    $table->boolean('is_hot')->default(false)->after('is_roll');
                }
                if (! Schema::hasColumn('CAT_items', 'is_complement')) {
                    $table->boolean('is_complement')->default(false)->after('is_hot');
                }
                if (! Schema::hasColumn('CAT_items', 'is_gift')) {
                    $table->boolean('is_gift')->default(false)->after('is_complement');
                }
                if (! Schema::hasColumn('CAT_items', 'is_accompanying')) {
                    $table->boolean('is_accompanying')->default(false)->after('is_gift');
                }
                if (! Schema::hasColumn('CAT_items', 'is_on_vitrine')) {
                    $table->boolean('is_on_vitrine')->default(false)->after('is_accompanying');
                }
            });
        }

        if (Schema::hasTable('CAT_sets') && ! Schema::hasColumn('CAT_sets', 'is_on_vitrine')) {
            Schema::table('CAT_sets', function (Blueprint $table): void {
                $table->boolean('is_on_vitrine')->default(false)->after('status');
            });
        }

        if (Schema::hasTable('CAT_product_tags') && Schema::hasTable('CAT_tags')) {
            $map = [
                'roll' => 'is_roll',
                'hot' => 'is_hot',
                'complement_pool' => 'is_complement',
                'gift_pool' => 'is_gift',
                'accompanying_pool' => 'is_accompanying',
            ];
            foreach ($map as $code => $column) {
                $ids = DB::table('CAT_product_tags as pt')
                    ->join('CAT_tags as t', 't.id', '=', 'pt.tag_id')
                    ->where('t.code', $code)
                    ->pluck('pt.product_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
                if ($ids === []) {
                    continue;
                }
                foreach (array_chunk($ids, 500) as $chunk) {
                    DB::table('CAT_items')->whereIn('id', $chunk)->update([$column => true]);
                }
            }
        }

        // Витрина по умолчанию: активные товары/наборы, уже стоящие в категориях на витрине.
        if (Schema::hasTable('CAT_category_entries') && Schema::hasTable('CAT_categories')) {
            $productIds = DB::table('CAT_category_entries as e')
                ->join('CAT_categories as c', 'c.id', '=', 'e.category_id')
                ->where('c.is_on_vitrine', true)
                ->where('e.entry_kind', 'product')
                ->pluck('e.entry_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
            foreach (array_chunk($productIds, 500) as $chunk) {
                DB::table('CAT_items')->whereIn('id', $chunk)->update(['is_on_vitrine' => true]);
            }

            $setIds = DB::table('CAT_category_entries as e')
                ->join('CAT_categories as c', 'c.id', '=', 'e.category_id')
                ->where('c.is_on_vitrine', true)
                ->where('e.entry_kind', 'set')
                ->pluck('e.entry_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
            foreach (array_chunk($setIds, 500) as $chunk) {
                DB::table('CAT_sets')->whereIn('id', $chunk)->update(['is_on_vitrine' => true]);
            }
        }

        Schema::dropIfExists('CAT_entry_tag_assigns');
        Schema::dropIfExists('CAT_product_tags');
        Schema::dropIfExists('CAT_tags');
    }

    public function down(): void
    {
        // Tag dictionary не восстанавливаем — только откат колонок.
        if (Schema::hasTable('CAT_items')) {
            Schema::table('CAT_items', function (Blueprint $table): void {
                foreach (['is_roll', 'is_hot', 'is_complement', 'is_gift', 'is_accompanying', 'is_on_vitrine'] as $column) {
                    if (Schema::hasColumn('CAT_items', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('CAT_sets') && Schema::hasColumn('CAT_sets', 'is_on_vitrine')) {
            Schema::table('CAT_sets', function (Blueprint $table): void {
                $table->dropColumn('is_on_vitrine');
            });
        }
    }
};
