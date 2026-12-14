<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Analytics P0: JSON phase_marks (write-once) + cancel/write_off reasons.
 * No separate *_at columns (released_at stays).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ORD_orders', function (Blueprint $table): void {
            $table->json('phase_marks')->nullable()->after('released_at');
            $table->string('cancel_reason', 255)->nullable()->after('phase_marks');
            $table->string('write_off_reason', 255)->nullable()->after('cancel_reason');
        });

        Schema::table('DLV_route_sheets', function (Blueprint $table): void {
            $table->json('phase_marks')->nullable()->after('courier_id');
        });

        Schema::table('DLV_route_stops', function (Blueprint $table): void {
            $table->json('phase_marks')->nullable()->after('settlement_note');
        });
    }

    public function down(): void
    {
        Schema::table('ORD_orders', function (Blueprint $table): void {
            $table->dropColumn(['phase_marks', 'cancel_reason', 'write_off_reason']);
        });

        Schema::table('DLV_route_sheets', function (Blueprint $table): void {
            $table->dropColumn('phase_marks');
        });

        Schema::table('DLV_route_stops', function (Blueprint $table): void {
            $table->dropColumn('phase_marks');
        });
    }
};
