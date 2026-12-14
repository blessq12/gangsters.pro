<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Цена = только сумма; filter-тег без is_active.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('CAT_item_prices') && Schema::hasColumn('CAT_item_prices', 'is_available')) {
            Schema::table('CAT_item_prices', function (Blueprint $table): void {
                $table->dropColumn('is_available');
            });
        }

        if (Schema::hasTable('CAT_set_prices') && Schema::hasColumn('CAT_set_prices', 'is_available')) {
            Schema::table('CAT_set_prices', function (Blueprint $table): void {
                $table->dropColumn('is_available');
            });
        }

        if (Schema::hasTable('CAT_filter_tags') && Schema::hasColumn('CAT_filter_tags', 'is_active')) {
            Schema::table('CAT_filter_tags', function (Blueprint $table): void {
                $table->dropColumn('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('CAT_item_prices') && ! Schema::hasColumn('CAT_item_prices', 'is_available')) {
            Schema::table('CAT_item_prices', function (Blueprint $table): void {
                $table->boolean('is_available')->default(true);
            });
        }

        if (Schema::hasTable('CAT_set_prices') && ! Schema::hasColumn('CAT_set_prices', 'is_available')) {
            Schema::table('CAT_set_prices', function (Blueprint $table): void {
                $table->boolean('is_available')->default(true);
            });
        }

        if (Schema::hasTable('CAT_filter_tags') && ! Schema::hasColumn('CAT_filter_tags', 'is_active')) {
            Schema::table('CAT_filter_tags', function (Blueprint $table): void {
                $table->boolean('is_active')->default(true);
            });
        }
    }
};
