<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('PRD_product_images')) {
            return;
        }

        Schema::table('PRD_product_images', function (Blueprint $table): void {
            if (! Schema::hasColumn('PRD_product_images', 'path_thumb')) {
                $table->string('path_thumb')->nullable()->after('path');
            }

            if (! Schema::hasColumn('PRD_product_images', 'path_medium')) {
                $table->string('path_medium')->nullable()->after('path_thumb');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('PRD_product_images')) {
            return;
        }

        Schema::table('PRD_product_images', function (Blueprint $table): void {
            if (Schema::hasColumn('PRD_product_images', 'path_medium')) {
                $table->dropColumn('path_medium');
            }

            if (Schema::hasColumn('PRD_product_images', 'path_thumb')) {
                $table->dropColumn('path_thumb');
            }
        });
    }
};
