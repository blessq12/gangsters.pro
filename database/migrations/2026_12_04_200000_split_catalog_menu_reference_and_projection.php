<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * W1: Catalog = Category/Tag/Set (без branch); Menu = offers/placements/entries/tags.
 *
 * Merge strategy (честная):
 * - category: ключ slug; primary = min(branch_id), min(id); конфликт name/roles → log
 * - tag: ключ code; primary = min(branch_id); конфликт label/color → log
 * - set: ключ slug; primary = min(branch_id); конфликт composition/name → log; offer с ценой филиала
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('CAT_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->string('role', 32)->nullable(); // accompanying|complement|gift|null
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('CAT_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('label');
            $table->string('color', 32);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('CAT_sets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
        });

        Schema::create('CAT_set_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('set_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');

            $table->foreign('set_id')->references('id')->on('CAT_sets')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
            $table->unique(['set_id', 'product_id']);
        });

        Schema::create('CMP_branch_category_placements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('category_id');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_included')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'category_id'], 'cmp_branch_cat_placement_uq');
            $table->index('branch_id');
            $table->foreign('branch_id')->references('id')->on('CMP_branches')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('CAT_categories')->cascadeOnDelete();
        });

        Schema::create('CMP_branch_set_offers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('set_id');
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('price_kopecks')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'set_id'], 'cmp_branch_set_offer_uq');
            $table->index('branch_id');
            $table->foreign('branch_id')->references('id')->on('CMP_branches')->cascadeOnDelete();
            $table->foreign('set_id')->references('id')->on('CAT_sets')->cascadeOnDelete();
        });

        Schema::create('CMP_branch_category_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('category_id');
            $table->string('entry_kind', 16);
            $table->unsignedBigInteger('entry_id');
            $table->unsignedInteger('sort_order')->default(0);

            $table->foreign('branch_id')->references('id')->on('CMP_branches')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('CAT_categories')->cascadeOnDelete();
            $table->unique(
                ['branch_id', 'category_id', 'entry_kind', 'entry_id'],
                'cmp_branch_cat_entry_v2_uq',
            );
            $table->index(['entry_kind', 'entry_id']);
        });

        Schema::create('CMP_branch_entry_tag_assigns', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('tag_id');
            $table->string('entry_kind', 16);
            $table->unsignedBigInteger('entry_id');

            $table->foreign('branch_id')->references('id')->on('CMP_branches')->cascadeOnDelete();
            $table->foreign('tag_id')->references('id')->on('CAT_tags')->cascadeOnDelete();
            $table->unique(
                ['branch_id', 'tag_id', 'entry_kind', 'entry_id'],
                'cmp_branch_entry_tag_v2_uq',
            );
            $table->index(['entry_kind', 'entry_id']);
        });

        Schema::create('CAT_menu_split_conflicts', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 32); // category|tag|set
            $table->string('merge_key');
            $table->unsignedBigInteger('primary_branch_id')->nullable();
            $table->unsignedBigInteger('conflict_branch_id')->nullable();
            $table->json('primary_snapshot')->nullable();
            $table->json('conflict_snapshot')->nullable();
            $table->string('reason');
            $table->timestamp('created_at')->useCurrent();
        });

        $this->migrateReferenceData();
    }

    public function down(): void
    {
        Schema::dropIfExists('CAT_menu_split_conflicts');
        Schema::dropIfExists('CMP_branch_entry_tag_assigns');
        Schema::dropIfExists('CMP_branch_category_entries');
        Schema::dropIfExists('CMP_branch_set_offers');
        Schema::dropIfExists('CMP_branch_category_placements');
        Schema::dropIfExists('CAT_set_lines');
        Schema::dropIfExists('CAT_sets');
        Schema::dropIfExists('CAT_tags');
        Schema::dropIfExists('CAT_categories');
    }

    private function migrateReferenceData(): void
    {
        if (! Schema::hasTable('CMP_branch_categories')) {
            return;
        }

        $categoryMap = $this->migrateCategories();
        $tagMap = $this->migrateTags();
        $setMap = $this->migrateSets();
        $this->migrateCategoryEntries($categoryMap, $setMap);
        $this->migrateEntryTags($tagMap, $setMap);
    }

    /**
     * @return array<int, int> old branch category id → CAT category id
     */
    private function migrateCategories(): array
    {
        $rows = DB::table('CMP_branch_categories')
            ->orderBy('slug')
            ->orderBy('branch_id')
            ->orderBy('id')
            ->get();

        /** @var array<string, object> $primaryBySlug */
        $primaryBySlug = [];
        /** @var array<int, int> $map */
        $map = [];

        foreach ($rows as $row) {
            $slug = (string) $row->slug;
            $role = $this->roleFromFlags(
                (bool) $row->is_accompanying,
                (bool) $row->is_complement,
                (bool) $row->is_gift,
            );

            if (! isset($primaryBySlug[$slug])) {
                $catId = DB::table('CAT_categories')->insertGetId([
                    'name' => (string) $row->name,
                    'slug' => $slug,
                    'is_active' => (bool) $row->is_active,
                    'role' => $role,
                    'sort_order' => (int) $row->sort_order,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $primaryBySlug[$slug] = (object) [
                    'id' => $catId,
                    'branch_id' => (int) $row->branch_id,
                    'name' => (string) $row->name,
                    'role' => $role,
                    'is_active' => (bool) $row->is_active,
                ];
            } else {
                $primary = $primaryBySlug[$slug];
                $catId = (int) $primary->id;
                if (
                    $primary->name !== (string) $row->name
                    || $primary->role !== $role
                    || (bool) $primary->is_active !== (bool) $row->is_active
                ) {
                    $this->logConflict('category', $slug, (int) $primary->branch_id, (int) $row->branch_id, [
                        'name' => $primary->name,
                        'role' => $primary->role,
                        'is_active' => $primary->is_active,
                    ], [
                        'name' => (string) $row->name,
                        'role' => $role,
                        'is_active' => (bool) $row->is_active,
                    ], 'slug collision: kept primary branch definition');
                }
            }

            $map[(int) $row->id] = $catId;

            DB::table('CMP_branch_category_placements')->updateOrInsert(
                [
                    'branch_id' => (int) $row->branch_id,
                    'category_id' => $catId,
                ],
                [
                    'sort_order' => (int) $row->sort_order,
                    'is_included' => (bool) $row->is_active,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        return $map;
    }

    /**
     * @return array<int, int> old branch tag id → CAT tag id
     */
    private function migrateTags(): array
    {
        $rows = DB::table('CMP_branch_tags')
            ->orderBy('code')
            ->orderBy('branch_id')
            ->orderBy('id')
            ->get();

        /** @var array<string, object> $primaryByCode */
        $primaryByCode = [];
        /** @var array<int, int> $map */
        $map = [];

        foreach ($rows as $row) {
            $code = (string) $row->code;
            if (! isset($primaryByCode[$code])) {
                $tagId = DB::table('CAT_tags')->insertGetId([
                    'code' => $code,
                    'label' => (string) $row->label,
                    'color' => (string) $row->color,
                    'is_active' => (bool) $row->is_active,
                    'sort_order' => (int) $row->sort_order,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $primaryByCode[$code] = (object) [
                    'id' => $tagId,
                    'branch_id' => (int) $row->branch_id,
                    'label' => (string) $row->label,
                    'color' => (string) $row->color,
                ];
            } else {
                $primary = $primaryByCode[$code];
                $tagId = (int) $primary->id;
                if ($primary->label !== (string) $row->label || $primary->color !== (string) $row->color) {
                    $this->logConflict('tag', $code, (int) $primary->branch_id, (int) $row->branch_id, [
                        'label' => $primary->label,
                        'color' => $primary->color,
                    ], [
                        'label' => (string) $row->label,
                        'color' => (string) $row->color,
                    ], 'code collision: kept primary branch definition');
                }
            }
            $map[(int) $row->id] = $tagId;
        }

        return $map;
    }

    /**
     * @return array<int, int> old branch set id → CAT set id
     */
    private function migrateSets(): array
    {
        $rows = DB::table('CMP_branch_sets')
            ->orderBy('slug')
            ->orderBy('branch_id')
            ->orderBy('id')
            ->get();

        /** @var array<string, object> $primaryBySlug */
        $primaryBySlug = [];
        /** @var array<int, int> $map */
        $map = [];

        foreach ($rows as $row) {
            $slug = (string) $row->slug;
            $oldSetId = (int) $row->id;
            $lines = DB::table('CMP_branch_set_lines')
                ->where('set_id', $oldSetId)
                ->orderBy('catalog_item_id')
                ->get();
            $composition = [];
            foreach ($lines as $line) {
                $pid = (int) $line->catalog_item_id;
                $composition[$pid] = ($composition[$pid] ?? 0) + (int) $line->quantity;
            }
            ksort($composition);

            if (! isset($primaryBySlug[$slug])) {
                $setId = DB::table('CAT_sets')->insertGetId([
                    'name' => (string) $row->name,
                    'slug' => $slug,
                    'description' => $row->description,
                    'status' => (string) ($row->status ?: 'active'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                foreach ($composition as $productId => $qty) {
                    DB::table('CAT_set_lines')->insert([
                        'set_id' => $setId,
                        'product_id' => $productId,
                        'quantity' => $qty,
                    ]);
                }
                $primaryBySlug[$slug] = (object) [
                    'id' => $setId,
                    'branch_id' => (int) $row->branch_id,
                    'name' => (string) $row->name,
                    'composition' => $composition,
                ];
            } else {
                $primary = $primaryBySlug[$slug];
                $setId = (int) $primary->id;
                if (
                    $primary->name !== (string) $row->name
                    || $primary->composition !== $composition
                ) {
                    $this->logConflict('set', $slug, (int) $primary->branch_id, (int) $row->branch_id, [
                        'name' => $primary->name,
                        'composition' => $primary->composition,
                    ], [
                        'name' => (string) $row->name,
                        'composition' => $composition,
                    ], 'slug collision: kept primary composition');
                }
            }

            $map[$oldSetId] = $setId;

            DB::table('CMP_branch_set_offers')->updateOrInsert(
                [
                    'branch_id' => (int) $row->branch_id,
                    'set_id' => $setId,
                ],
                [
                    'is_available' => (bool) $row->is_available,
                    'price_kopecks' => (int) $row->price_kopecks,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $categoryMap
     * @param  array<int, int>  $setMap
     */
    private function migrateCategoryEntries(array $categoryMap, array $setMap): void
    {
        $items = DB::table('CMP_branch_category_items as i')
            ->join('CMP_branch_categories as c', 'c.id', '=', 'i.category_id')
            ->select(['i.*', 'c.branch_id'])
            ->get();

        foreach ($items as $item) {
            $oldCategoryId = (int) $item->category_id;
            $newCategoryId = $categoryMap[$oldCategoryId] ?? null;
            if ($newCategoryId === null) {
                continue;
            }

            $entryKind = (string) $item->entry_kind;
            $entryId = (int) $item->entry_id;
            if ($entryKind === 'set') {
                $entryId = $setMap[$entryId] ?? $entryId;
            }

            DB::table('CMP_branch_category_entries')->updateOrInsert(
                [
                    'branch_id' => (int) $item->branch_id,
                    'category_id' => $newCategoryId,
                    'entry_kind' => $entryKind,
                    'entry_id' => $entryId,
                ],
                [
                    'sort_order' => (int) $item->sort_order,
                ],
            );
        }
    }

    /**
     * @param  array<int, int>  $tagMap
     * @param  array<int, int>  $setMap
     */
    private function migrateEntryTags(array $tagMap, array $setMap): void
    {
        $rows = DB::table('CMP_branch_entry_tags as et')
            ->join('CMP_branch_tags as t', 't.id', '=', 'et.tag_id')
            ->select(['et.*', 't.branch_id'])
            ->get();

        foreach ($rows as $row) {
            $newTagId = $tagMap[(int) $row->tag_id] ?? null;
            if ($newTagId === null) {
                continue;
            }
            $entryKind = (string) $row->entry_kind;
            $entryId = (int) $row->entry_id;
            if ($entryKind === 'set') {
                $entryId = $setMap[$entryId] ?? $entryId;
            }

            DB::table('CMP_branch_entry_tag_assigns')->updateOrInsert(
                [
                    'branch_id' => (int) $row->branch_id,
                    'tag_id' => $newTagId,
                    'entry_kind' => $entryKind,
                    'entry_id' => $entryId,
                ],
                [],
            );
        }
    }

    private function roleFromFlags(bool $accompanying, bool $complement, bool $gift): ?string
    {
        $flags = (int) $accompanying + (int) $complement + (int) $gift;
        if ($flags > 1) {
            // exclusive broken in source — pick gift > complement > accompanying for migrate, log separately
            if ($gift) {
                return 'gift';
            }
            if ($complement) {
                return 'complement';
            }

            return 'accompanying';
        }
        if ($accompanying) {
            return 'accompanying';
        }
        if ($complement) {
            return 'complement';
        }
        if ($gift) {
            return 'gift';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $primary
     * @param  array<string, mixed>  $conflict
     */
    private function logConflict(
        string $entityType,
        string $mergeKey,
        int $primaryBranchId,
        int $conflictBranchId,
        array $primary,
        array $conflict,
        string $reason,
    ): void {
        DB::table('CAT_menu_split_conflicts')->insert([
            'entity_type' => $entityType,
            'merge_key' => $mergeKey,
            'primary_branch_id' => $primaryBranchId,
            'conflict_branch_id' => $conflictBranchId,
            'primary_snapshot' => json_encode($primary, JSON_UNESCAPED_UNICODE),
            'conflict_snapshot' => json_encode($conflict, JSON_UNESCAPED_UNICODE),
            'reason' => $reason,
            'created_at' => now(),
        ]);

        Log::warning('Catalog/Menu split merge conflict', [
            'entity_type' => $entityType,
            'merge_key' => $mergeKey,
            'primary_branch_id' => $primaryBranchId,
            'conflict_branch_id' => $conflictBranchId,
            'reason' => $reason,
        ]);
    }
};
