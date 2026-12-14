<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drop Product/Set/Category active|status|archived_at; keep is_on_vitrine for visibility.
 * ProductSize.is_active is unrelated and stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('CAT_items')) {
            if (Schema::hasColumn('CAT_items', 'status') || Schema::hasColumn('CAT_items', 'archived_at')) {
                $query = DB::table('CAT_items');
                if (Schema::hasColumn('CAT_items', 'status') && Schema::hasColumn('CAT_items', 'archived_at')) {
                    $query->where(function ($q): void {
                        $q->where('status', '!=', 'active')->orWhereNotNull('archived_at');
                    });
                } elseif (Schema::hasColumn('CAT_items', 'status')) {
                    $query->where('status', '!=', 'active');
                } else {
                    $query->whereNotNull('archived_at');
                }
                $query->update(['is_on_vitrine' => false]);
            }

            Schema::table('CAT_items', function (Blueprint $table): void {
                if (Schema::hasColumn('CAT_items', 'status')) {
                    $table->dropColumn('status');
                }
                if (Schema::hasColumn('CAT_items', 'archived_at')) {
                    $table->dropColumn('archived_at');
                }
            });
        }

        if (Schema::hasTable('CAT_sets') && Schema::hasColumn('CAT_sets', 'status')) {
            DB::table('CAT_sets')
                ->where('status', '!=', 'active')
                ->update(['is_on_vitrine' => false]);

            Schema::table('CAT_sets', function (Blueprint $table): void {
                $table->dropColumn('status');
            });
        }

        if (Schema::hasTable('CAT_categories') && Schema::hasColumn('CAT_categories', 'is_active')) {
            DB::table('CAT_categories')
                ->where('is_active', false)
                ->update(['is_on_vitrine' => false]);

            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->dropColumn('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('CAT_categories') && ! Schema::hasColumn('CAT_categories', 'is_active')) {
            Schema::table('CAT_categories', function (Blueprint $table): void {
                $table->boolean('is_active')->default(true)->after('name');
            });
            DB::table('CAT_categories')->update(['is_active' => DB::raw('is_on_vitrine')]);
        }

        if (Schema::hasTable('CAT_sets') && ! Schema::hasColumn('CAT_sets', 'status')) {
            Schema::table('CAT_sets', function (Blueprint $table): void {
                $table->string('status', 32)->default('active')->after('description');
            });
            DB::table('CAT_sets')->where('is_on_vitrine', false)->update(['status' => 'archived']);
        }

        if (Schema::hasTable('CAT_items')) {
            if (! Schema::hasColumn('CAT_items', 'status')) {
                Schema::table('CAT_items', function (Blueprint $table): void {
                    $table->string('status', 32)->default('active')->after('description');
                });
            }
            if (! Schema::hasColumn('CAT_items', 'archived_at')) {
                Schema::table('CAT_items', function (Blueprint $table): void {
                    $table->timestamp('archived_at')->nullable()->after('is_on_vitrine');
                });
            }
            DB::table('CAT_items')->where('is_on_vitrine', false)->update([
                'status' => 'archived',
                'archived_at' => now(),
            ]);
        }
    }
};
