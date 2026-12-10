<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ANA_order_transitions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->string('from_status');
            $table->string('to_status');
            $table->timestamp('occurred_at');
            $table->unsignedBigInteger('actor_employee_id')->nullable()->index();
            $table->string('source')->nullable();

            $table->unique(
                ['order_id', 'from_status', 'to_status', 'occurred_at'],
                'ana_order_transitions_idempotent',
            );

            $table->foreign('order_id')->references('id')->on('ORD_orders')->cascadeOnDelete();
        });

        Schema::create('ANA_ticket_line_timings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('ticket_id')->index();
            $table->unsignedBigInteger('line_id');
            $table->string('phase');
            $table->timestamp('occurred_at');
            $table->unsignedBigInteger('employee_id')->nullable()->index();

            $table->unique(
                ['ticket_id', 'line_id', 'phase', 'occurred_at'],
                'ana_ticket_line_timings_idempotent',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ANA_ticket_line_timings');
        Schema::dropIfExists('ANA_order_transitions');
    }
};
