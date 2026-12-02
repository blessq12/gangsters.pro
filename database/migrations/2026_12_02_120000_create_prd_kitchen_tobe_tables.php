<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Production to-be: OrderKitchenView, WorkUnit, сессии станций. Не трогает PRD_tickets. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('PRD_kitchen_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('branch_id')->index();
            $table->timestamp('opened_at');
            $table->boolean('cutting_gate_open')->default(false);
            $table->boolean('assembly_gate_open')->default(false);
            $table->boolean('cancelled')->default(false)->index();
            $table->unsignedInteger('next_unit_seq')->default(1);
            $table->timestamps();
        });

        Schema::create('PRD_kitchen_units', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('kitchen_order_id');
            $table->string('unit_key', 64);
            $table->unsignedBigInteger('product_id')->index();
            $table->string('name');
            $table->string('class', 16)->index();
            $table->string('status', 32)->index();
            $table->unsignedBigInteger('station_id')->nullable()->index();
            $table->string('batch_id', 64)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->foreign('kitchen_order_id')
                ->references('id')
                ->on('PRD_kitchen_orders')
                ->cascadeOnDelete();
            $table->unique(['kitchen_order_id', 'unit_key']);
            $table->index(['kitchen_order_id', 'position']);
        });

        Schema::create('PRD_station_shifts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('station_id');
            $table->string('category', 16);
            $table->string('account_number', 64);
            $table->timestamp('claimed_at');
            $table->timestamps();

            $table->unique(['branch_id', 'station_id']);
            $table->index(['branch_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('PRD_station_shifts');
        Schema::dropIfExists('PRD_kitchen_units');
        Schema::dropIfExists('PRD_kitchen_orders');
    }
};
