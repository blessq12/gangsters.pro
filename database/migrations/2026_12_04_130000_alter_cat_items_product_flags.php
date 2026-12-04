<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('CAT_items', function (Blueprint $table): void {
            $table->dropColumn('is_system');
        });

        Schema::table('CAT_items', function (Blueprint $table): void {
            $table->boolean('is_hot')->default(false)->after('is_roll');
            $table->boolean('is_drink')->default(false)->after('is_hot');
        });
    }

    public function down(): void
    {
        Schema::table('CAT_items', function (Blueprint $table): void {
            $table->dropColumn(['is_hot', 'is_drink']);
        });

        Schema::table('CAT_items', function (Blueprint $table): void {
            $table->boolean('is_system')->default(false)->after('status');
        });
    }
};
