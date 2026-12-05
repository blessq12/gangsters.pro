<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Web Push подписки сотрудников backoffice PWA. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('STF_employee_push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_id')->index();
            $table->string('endpoint', 768);
            $table->string('p256dh', 255);
            $table->string('auth', 255);
            $table->string('content_encoding', 32)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->unique('endpoint', 'stf_push_endpoint_unique');
            $table->foreign('employee_id')
                ->references('id')
                ->on('STF_employees')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('STF_employee_push_subscriptions');
    }
};
