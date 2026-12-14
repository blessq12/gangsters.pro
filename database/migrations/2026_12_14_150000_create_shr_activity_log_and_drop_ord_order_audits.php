<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('SHR_activity_log', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 64);
            $table->unsignedBigInteger('subject_id');
            $table->string('action', 96);
            $table->timestamp('occurred_at')->index();
            $table->string('actor_type', 32)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('source', 64)->nullable();
            $table->string('correlation_id', 128)->nullable();
            $table->json('payload');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id', 'occurred_at'], 'shr_activity_subject_occurred');
            $table->index('action');
            $table->unique('correlation_id');
        });

        if (Schema::hasTable('ORD_order_audits')) {
            $rows = DB::table('ORD_order_audits')->orderBy('id')->get();
            foreach ($rows as $row) {
                $changes = is_string($row->changes)
                    ? json_decode($row->changes, true)
                    : $row->changes;
                if (! is_array($changes)) {
                    $changes = [];
                }

                $fields = [];
                foreach ($changes as $change) {
                    if (is_array($change) && isset($change['field'])) {
                        $fields[] = (string) $change['field'];
                    }
                }

                $occurredAt = (string) $row->created_at;
                $authorId = $row->author_employee_id !== null ? (int) $row->author_employee_id : null;
                $correlation = sprintf('migrated:ord_order_audits:%d', (int) $row->id);

                DB::table('SHR_activity_log')->insert([
                    'subject_type' => 'order',
                    'subject_id' => (int) $row->order_id,
                    'action' => 'order.admin_updated',
                    'occurred_at' => $occurredAt,
                    'actor_type' => $authorId !== null && $authorId > 0 ? 'employee' : 'system',
                    'actor_id' => $authorId !== null && $authorId > 0 ? $authorId : null,
                    'source' => 'migration',
                    'correlation_id' => $correlation,
                    'payload' => json_encode([
                        'summary' => $fields === []
                            ? 'Админ-правка заказа'
                            : 'Админ-правка: '.implode(', ', $fields),
                        'changes' => array_values($changes),
                        'meta' => ['migrated_from' => 'ORD_order_audits'],
                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'created_at' => $occurredAt,
                ]);
            }

            Schema::dropIfExists('ORD_order_audits');
        }
    }

    public function down(): void
    {
        Schema::create('ORD_order_audits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('author_employee_id')->nullable()->index();
            $table->json('changes');
            $table->timestamp('created_at')->useCurrent()->index();

            $table->foreign('order_id')->references('id')->on('ORD_orders')->cascadeOnDelete();
        });

        Schema::dropIfExists('SHR_activity_log');
    }
};
