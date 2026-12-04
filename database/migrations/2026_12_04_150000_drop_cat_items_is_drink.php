<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('CAT_items', function (Blueprint $table): void {
            $table->dropColumn('is_drink');
        });
    }

    public function down(): void
    {
        Schema::table('CAT_items', function (Blueprint $table): void {
            $table->boolean('is_drink')->default(false)->after('is_hot');
        });
    }
};
