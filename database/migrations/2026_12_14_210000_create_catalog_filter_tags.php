<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Filter-теги витрины: словарь группировок + M2M на товары.
 * Не ProductFlags и не старый Tag dictionary.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('CAT_filter_tags')) {
            Schema::create('CAT_filter_tags', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('CAT_product_filter_tags')) {
            Schema::create('CAT_product_filter_tags', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('filter_tag_id');
                $table->primary(['product_id', 'filter_tag_id']);
                $table->index(['filter_tag_id', 'product_id']);
                $table->foreign('product_id')
                    ->references('id')
                    ->on('CAT_items')
                    ->cascadeOnDelete();
                $table->foreign('filter_tag_id')
                    ->references('id')
                    ->on('CAT_filter_tags')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('CAT_product_filter_tags');
        Schema::dropIfExists('CAT_filter_tags');
    }
};
