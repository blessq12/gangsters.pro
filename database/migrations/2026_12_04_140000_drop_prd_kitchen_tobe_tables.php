<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('PRD_station_shifts');
        Schema::dropIfExists('PRD_kitchen_units');
        Schema::dropIfExists('PRD_kitchen_orders');
    }

    public function down(): void
    {
        // Историческая create-миграция to-be остаётся в репо; down не восстанавливает схему.
    }
};
