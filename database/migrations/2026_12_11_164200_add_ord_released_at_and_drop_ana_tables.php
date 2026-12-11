<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ORD_orders', function (Blueprint $table): void {
            $table->timestamp('released_at')->nullable()->after('scheduled_at')->index();
        });

        if (Schema::hasTable('ANA_order_transitions')) {
            $driver = Schema::getConnection()->getDriverName();
            if ($driver === 'sqlite') {
                DB::statement(
                    'UPDATE ORD_orders
                     SET released_at = (
                         SELECT MIN(t.occurred_at)
                         FROM ANA_order_transitions AS t
                         WHERE t.order_id = ORD_orders.id
                           AND t.to_status = \'confirmed\'
                     )
                     WHERE released_at IS NULL',
                );
            } else {
                DB::statement(
                    'UPDATE ORD_orders AS o
                     INNER JOIN (
                         SELECT order_id, MIN(occurred_at) AS released_at
                         FROM ANA_order_transitions
                         WHERE to_status = \'confirmed\'
                         GROUP BY order_id
                     ) AS t ON t.order_id = o.id
                     SET o.released_at = t.released_at
                     WHERE o.released_at IS NULL',
                );
            }
        }

        Schema::dropIfExists('ANA_ticket_line_timings');
        Schema::dropIfExists('ANA_order_transitions');
    }

    public function down(): void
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

        Schema::table('ORD_orders', function (Blueprint $table): void {
            $table->dropColumn('released_at');
        });
    }
};
