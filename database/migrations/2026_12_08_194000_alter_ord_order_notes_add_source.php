<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ORD_order_notes', function (Blueprint $table): void {
            $table->string('source', 16)->default('staff')->after('author_employee_id');
        });
    }

    public function down(): void
    {
        Schema::table('ORD_order_notes', function (Blueprint $table): void {
            $table->dropColumn('source');
        });
    }
};
