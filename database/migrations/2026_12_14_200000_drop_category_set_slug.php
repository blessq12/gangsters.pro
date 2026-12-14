<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Категории и наборы больше не используют slug (остаётся только у CAT_items).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('CAT_categories') && Schema::hasColumn('CAT_categories', 'slug')) {
            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->dropUnique(['slug']);
            });
            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->dropColumn('slug');
            });
        }

        if (Schema::hasTable('CAT_sets') && Schema::hasColumn('CAT_sets', 'slug')) {
            Schema::table('CAT_sets', function (Blueprint $table): void {
                $table->dropUnique(['slug']);
            });
            Schema::table('CAT_sets', function (Blueprint $table): void {
                $table->dropColumn('slug');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('CAT_categories') && ! Schema::hasColumn('CAT_categories', 'slug')) {
            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->string('slug')->nullable()->after('name');
            });
        }

        if (Schema::hasTable('CAT_sets') && ! Schema::hasColumn('CAT_sets', 'slug')) {
            Schema::table('CAT_sets', function (Blueprint $table): void {
                $table->string('slug')->nullable()->after('name');
            });
        }
    }
};