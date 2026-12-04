<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('set_id')->nullable()->after('is_hot');
            $table->string('set_name')->nullable()->after('set_id');
            $table->string('set_ref', 64)->nullable()->after('set_name');
        });
    }

    public function down(): void
    {
        Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
            $table->dropColumn(['set_id', 'set_name', 'set_ref']);
        });
    }
};
