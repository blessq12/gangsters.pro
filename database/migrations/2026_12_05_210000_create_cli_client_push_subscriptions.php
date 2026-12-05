<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Web Push подписки клиентов public PWA (не STF_employee_*). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('CLI_client_push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('client_id')->index();
            $table->string('endpoint', 768);
            $table->string('p256dh', 255);
            $table->string('auth', 255);
            $table->string('content_encoding', 32)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->unique('endpoint', 'cli_push_endpoint_unique');
            $table->foreign('client_id')
                ->references('id')
                ->on('CLI_clients')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('CLI_client_push_subscriptions');
    }
};
