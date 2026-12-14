<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M1→M5: CMP_branch_* (цены/витрина/entries/entry-tags) → CAT_* без branch_id.
 * Один филиал (M0): копируем as-is, без выбора canonical.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createCatalogProjectionTables();
        $this->addIsOnVitrine();
        $this->copyFromSingleBranch();
        $this->assertCounts();
        $this->dropMenuBranchTables();
    }

    public function down(): void
    {
        throw new RuntimeException('Откат merge Menu→Catalog не поддерживается.');
    }

    private function createCatalogProjectionTables(): void
    {
        if (! Schema::hasTable('CAT_item_prices')) {
            Schema::create('CAT_item_prices', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('size_code', 64)->nullable();
                $table->boolean('is_available')->default(true);
                $table->unsignedInteger('price_kopecks')->default(0);
                $table->timestamps();

                $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
                $table->unique(['product_id', 'size_code'], 'cat_item_prices_product_size_uq');
                $table->index('product_id');
            });
        }

        if (! Schema::hasTable('CAT_set_prices')) {
            Schema::create('CAT_set_prices', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('set_id');
                $table->boolean('is_available')->default(true);
                $table->unsignedInteger('price_kopecks')->default(0);
                $table->timestamps();

                $table->foreign('set_id')->references('id')->on('CAT_sets')->cascadeOnDelete();
                $table->unique('set_id', 'cat_set_prices_set_uq');
            });
        }

        if (! Schema::hasTable('CAT_category_entries')) {
            Schema::create('CAT_category_entries', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('category_id');
                $table->string('entry_kind', 16);
                $table->unsignedBigInteger('entry_id');
                $table->unsignedInteger('sort_order')->default(0);

                $table->foreign('category_id')->references('id')->on('CAT_categories')->cascadeOnDelete();
                $table->unique(
                    ['category_id', 'entry_kind', 'entry_id'],
                    'cat_category_entries_uq',
                );
                $table->index(['entry_kind', 'entry_id']);
            });
        }

        if (! Schema::hasTable('CAT_entry_tag_assigns')) {
            Schema::create('CAT_entry_tag_assigns', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tag_id');
                $table->string('entry_kind', 16);
                $table->unsignedBigInteger('entry_id');

                $table->foreign('tag_id')->references('id')->on('CAT_tags')->cascadeOnDelete();
                $table->unique(
                    ['tag_id', 'entry_kind', 'entry_id'],
                    'cat_entry_tag_assigns_uq',
                );
                $table->index(['entry_kind', 'entry_id']);
            });
        }
    }

    private function addIsOnVitrine(): void
    {
        if (! Schema::hasColumn('CAT_categories', 'is_on_vitrine')) {
            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->boolean('is_on_vitrine')->default(false)->after('is_active');
            });
        }
    }

    private function copyFromSingleBranch(): void
    {
        if (! Schema::hasTable('CMP_branch_menu_items')) {
            return;
        }

        $branchIds = DB::table('CMP_branches')->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        if (count($branchIds) > 1) {
            throw new RuntimeException(
                'Merge Menu→Catalog: ожидается один филиал, найдено '.count($branchIds).'.',
            );
        }
        if ($branchIds === []) {
            return;
        }
        $branchId = $branchIds[0];

        $this->assertNoDuplicatePriceGrain($branchId);

        $now = now();

        $priceRows = DB::table('CMP_branch_menu_items')
            ->where('branch_id', $branchId)
            ->orderBy('id')
            ->get();
        foreach ($priceRows as $row) {
            DB::table('CAT_item_prices')->insert([
                'product_id' => (int) $row->catalog_item_id,
                'size_code' => $row->size_code !== null && trim((string) $row->size_code) !== ''
                    ? trim((string) $row->size_code)
                    : null,
                'is_available' => (bool) $row->is_available,
                'price_kopecks' => (int) $row->price_kopecks,
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $row->updated_at ?? $now,
            ]);
        }

        $setRows = DB::table('CMP_branch_set_offers')
            ->where('branch_id', $branchId)
            ->orderBy('id')
            ->get();
        foreach ($setRows as $row) {
            DB::table('CAT_set_prices')->insert([
                'set_id' => (int) $row->set_id,
                'is_available' => (bool) $row->is_available,
                'price_kopecks' => (int) $row->price_kopecks,
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $row->updated_at ?? $now,
            ]);
        }

        $placements = DB::table('CMP_branch_category_placements')
            ->where('branch_id', $branchId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        foreach ($placements as $row) {
            DB::table('CAT_categories')
                ->where('id', (int) $row->category_id)
                ->update([
                    'sort_order' => (int) $row->sort_order,
                    'is_on_vitrine' => (bool) $row->is_included,
                    'updated_at' => $now,
                ]);
        }

        $entryRows = DB::table('CMP_branch_category_entries')
            ->where('branch_id', $branchId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        foreach ($entryRows as $row) {
            $kind = (string) $row->entry_kind;
            $entryId = (int) $row->entry_id;
            if ($kind === 'product' && ! DB::table('CAT_items')->where('id', $entryId)->exists()) {
                throw new RuntimeException("Orphan category entry product #{$entryId}.");
            }
            if ($kind === 'set' && ! DB::table('CAT_sets')->where('id', $entryId)->exists()) {
                throw new RuntimeException("Orphan category entry set #{$entryId}.");
            }
            DB::table('CAT_category_entries')->insert([
                'category_id' => (int) $row->category_id,
                'entry_kind' => $kind,
                'entry_id' => $entryId,
                'sort_order' => (int) $row->sort_order,
            ]);
        }

        $tagRows = DB::table('CMP_branch_entry_tag_assigns')
            ->where('branch_id', $branchId)
            ->orderBy('id')
            ->get();
        foreach ($tagRows as $row) {
            DB::table('CAT_entry_tag_assigns')->insert([
                'tag_id' => (int) $row->tag_id,
                'entry_kind' => (string) $row->entry_kind,
                'entry_id' => (int) $row->entry_id,
            ]);
        }
    }

    private function assertNoDuplicatePriceGrain(int $branchId): void
    {
        $dupes = DB::table('CMP_branch_menu_items')
            ->select('catalog_item_id', 'size_code', DB::raw('COUNT(*) as c'))
            ->where('branch_id', $branchId)
            ->groupBy('catalog_item_id', 'size_code')
            ->having('c', '>', 1)
            ->get();
        if ($dupes->isNotEmpty()) {
            throw new RuntimeException('Duplicate CMP_branch_menu_items grain — abort migration.');
        }
    }

    private function assertCounts(): void
    {
        if (! Schema::hasTable('CMP_branch_menu_items')) {
            return;
        }

        $branchId = (int) (DB::table('CMP_branches')->orderBy('id')->value('id') ?? 0);
        if ($branchId < 1) {
            return;
        }

        $checks = [
            ['CMP_branch_menu_items', 'CAT_item_prices'],
            ['CMP_branch_set_offers', 'CAT_set_prices'],
            ['CMP_branch_category_entries', 'CAT_category_entries'],
            ['CMP_branch_entry_tag_assigns', 'CAT_entry_tag_assigns'],
        ];
        foreach ($checks as [$from, $to]) {
            $expected = DB::table($from)->where('branch_id', $branchId)->count();
            $actual = DB::table($to)->count();
            if ($expected !== $actual) {
                throw new RuntimeException("Count mismatch {$from}→{$to}: {$expected} vs {$actual}.");
            }
        }
    }

    private function dropMenuBranchTables(): void
    {
        Schema::dropIfExists('CMP_branch_entry_tag_assigns');
        Schema::dropIfExists('CMP_branch_category_entries');
        Schema::dropIfExists('CMP_branch_category_placements');
        Schema::dropIfExists('CMP_branch_set_offers');
        Schema::dropIfExists('CMP_branch_menu_items');
    }
};
