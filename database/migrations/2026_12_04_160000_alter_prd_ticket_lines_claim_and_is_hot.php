<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
            $table->boolean('is_hot')->default(false)->after('quantity');
            $table->unsignedBigInteger('in_progress_by')->nullable()->after('status');
            $table->timestamp('in_progress_at')->nullable()->after('in_progress_by');
        });

        Schema::table('ORD_order_lines', function (Blueprint $table): void {
            $table->boolean('is_hot')->default(false)->after('line_type');
        });
    }

    public function down(): void
    {
        Schema::table('PRD_ticket_lines', function (Blueprint $table): void {
            $table->dropColumn(['is_hot', 'in_progress_by', 'in_progress_at']);
        });

        Schema::table('ORD_order_lines', function (Blueprint $table): void {
            $table->dropColumn(['is_hot']);
        });
    }
};
