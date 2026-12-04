<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * W1: размерная сетка товара + techcard/set/menu/order per size_code.
 * Товары без сетки: size_code = null (legacy поведение).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('CAT_item_sizes')) {
            Schema::create('CAT_item_sizes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('code', 64);
                $table->string('label');
                $table->string('unit', 16);
                $table->decimal('amount', 12, 3)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
                $table->unique(['product_id', 'code'], 'cat_item_sizes_product_code_uq');
                $table->index(['product_id', 'sort_order']);
            });
        }

        // TechCard: FK сидит на unique(product_id) — сначала снять FK, потом unique.
        if (! Schema::hasColumn('CAT_tech_cards', 'size_code')) {
            Schema::table('CAT_tech_cards', function (Blueprint $table): void {
                $table->dropForeign(['product_id']);
            });
            Schema::table('CAT_tech_cards', function (Blueprint $table): void {
                $table->dropUnique(['product_id']);
                $table->string('size_code', 64)->nullable()->after('product_id');
            });
            Schema::table('CAT_tech_cards', function (Blueprint $table): void {
                $table->unique(['product_id', 'size_code'], 'cat_tech_cards_product_size_uq');
                $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('CAT_set_lines', 'size_code')) {
            Schema::table('CAT_set_lines', function (Blueprint $table): void {
                $table->dropForeign(['set_id']);
                $table->dropForeign(['product_id']);
            });
            Schema::table('CAT_set_lines', function (Blueprint $table): void {
                $table->dropUnique(['set_id', 'product_id']);
                $table->string('size_code', 64)->nullable()->after('product_id');
                $table->unique(['set_id', 'product_id', 'size_code'], 'cat_set_lines_set_product_size_uq');
                $table->foreign('set_id')->references('id')->on('CAT_sets')->cascadeOnDelete();
                $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('CMP_branch_menu_items', 'size_code')) {
            Schema::table('CMP_branch_menu_items', function (Blueprint $table): void {
                $table->dropForeign(['branch_id']);
                $table->dropForeign(['catalog_item_id']);
            });
            Schema::table('CMP_branch_menu_items', function (Blueprint $table): void {
                $table->dropUnique(['branch_id', 'catalog_item_id']);
                $table->string('size_code', 64)->nullable()->after('catalog_item_id');
                $table->unique(
                    ['branch_id', 'catalog_item_id', 'size_code'],
                    'cmp_branch_menu_branch_item_size_uq',
                );
                $table->foreign('branch_id')->references('id')->on('CMP_branches')->cascadeOnDelete();
                $table->foreign('catalog_item_id')->references('id')->on('CAT_items')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('ORD_order_lines') && ! Schema::hasColumn('ORD_order_lines', 'size_code')) {
            Schema::table('ORD_order_lines', function (Blueprint $table): void {
                $table->string('size_code', 64)->nullable()->after('product_id');
                $table->string('size_label')->nullable()->after('size_code');
            });
        }

        if (Schema::hasTable('PRD_ticket_lines')) {
            Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
                if (! Schema::hasColumn('PRD_ticket_lines', 'size_code')) {
                    $table->string('size_code', 64)->nullable()->after('product_id');
                }
                if (! Schema::hasColumn('PRD_ticket_lines', 'size_label')) {
                    $table->string('size_label')->nullable()->after('size_code');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('PRD_ticket_lines')) {
            Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
                if (Schema::hasColumn('PRD_ticket_lines', 'size_label')) {
                    $table->dropColumn('size_label');
                }
                if (Schema::hasColumn('PRD_ticket_lines', 'size_code')) {
                    $table->dropColumn('size_code');
                }
            });
        }

        if (Schema::hasTable('ORD_order_lines') && Schema::hasColumn('ORD_order_lines', 'size_code')) {
            Schema::table('ORD_order_lines', function (Blueprint $table): void {
                $table->dropColumn(['size_code', 'size_label']);
            });
        }

        DB::table('CMP_branch_menu_items')->whereNotNull('size_code')->delete();

        if (Schema::hasColumn('CMP_branch_menu_items', 'size_code')) {
            Schema::table('CMP_branch_menu_items', function (Blueprint $table): void {
                $table->dropForeign(['branch_id']);
                $table->dropForeign(['catalog_item_id']);
            });
            Schema::table('CMP_branch_menu_items', function (Blueprint $table): void {
                $table->dropUnique('cmp_branch_menu_branch_item_size_uq');
                $table->dropColumn('size_code');
                $table->unique(['branch_id', 'catalog_item_id']);
                $table->foreign('branch_id')->references('id')->on('CMP_branches')->cascadeOnDelete();
                $table->foreign('catalog_item_id')->references('id')->on('CAT_items')->cascadeOnDelete();
            });
        }

        if (Schema::hasColumn('CAT_set_lines', 'size_code')) {
            Schema::table('CAT_set_lines', function (Blueprint $table): void {
                $table->dropForeign(['set_id']);
                $table->dropForeign(['product_id']);
            });
            Schema::table('CAT_set_lines', function (Blueprint $table): void {
                $table->dropUnique('cat_set_lines_set_product_size_uq');
                $table->dropColumn('size_code');
                $table->unique(['set_id', 'product_id']);
                $table->foreign('set_id')->references('id')->on('CAT_sets')->cascadeOnDelete();
                $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
            });
        }

        if (Schema::hasColumn('CAT_tech_cards', 'size_code')) {
            Schema::table('CAT_tech_cards', function (Blueprint $table): void {
                $table->dropForeign(['product_id']);
            });
            Schema::table('CAT_tech_cards', function (Blueprint $table): void {
                $table->dropUnique('cat_tech_cards_product_size_uq');
                $table->dropColumn('size_code');
                $table->unique(['product_id']);
                $table->foreign('product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
            });
        }

        Schema::dropIfExists('CAT_item_sizes');
    }
};
