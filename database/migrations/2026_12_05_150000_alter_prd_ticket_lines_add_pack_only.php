<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pack_only: комплектные линии тикета — не кухня, сразу done, только сборка админом.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('PRD_ticket_lines')) {
            return;
        }
        if (Schema::hasColumn('PRD_ticket_lines', 'pack_only')) {
            return;
        }
        Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
            $table->boolean('pack_only')->default(false)->after('is_hot');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('PRD_ticket_lines')) {
            return;
        }
        if (! Schema::hasColumn('PRD_ticket_lines', 'pack_only')) {
            return;
        }
        Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
            $table->dropColumn('pack_only');
        });
    }
};
