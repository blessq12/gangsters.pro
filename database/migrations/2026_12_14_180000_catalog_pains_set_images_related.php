<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P1: изображения наборов. P5: связанные товары A→B.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('CAT_set_images')) {
            Schema::create('CAT_set_images', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('set_id');
                $table->string('path');
                $table->string('disk')->default('public');
                $table->unsignedInteger('sort_order')->default(0);
                $table->json('focus')->nullable();
                $table->timestamps();

                $table->foreign('set_id')->references('id')->on('CAT_sets')->cascadeOnDelete();
                $table->index(['set_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('CAT_product_relations')) {
            Schema::create('CAT_product_relations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('from_product_id');
                $table->unsignedBigInteger('to_product_id');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('from_product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
                $table->foreign('to_product_id')->references('id')->on('CAT_items')->cascadeOnDelete();
                $table->unique(['from_product_id', 'to_product_id'], 'cat_product_relations_uq');
                $table->index(['from_product_id', 'sort_order']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('CAT_product_relations');
        Schema::dropIfExists('CAT_set_images');
    }
};
