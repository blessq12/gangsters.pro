<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('STF_employee_roles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('role', 32);
            $table->timestamps();

            $table->unique(['employee_id', 'role']);
            $table->index('role');
            $table->foreign('employee_id')
                ->references('id')
                ->on('STF_employees')
                ->cascadeOnDelete();
        });

        $now = now();
        $rows = DB::table('STF_employees')->select(['id', 'role'])->get();
        foreach ($rows as $row) {
            $role = trim((string) ($row->role ?? ''));
            if ($role === '') {
                continue;
            }
            DB::table('STF_employee_roles')->insert([
                'employee_id' => (int) $row->id,
                'role' => $role,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('STF_employees', function (Blueprint $table): void {
            $table->string('pin_hash')->nullable()->after('password_hash');
        });

        Schema::table('STF_employees', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('STF_employees', function (Blueprint $table): void {
            $table->string('role', 32)->default('administrator')->after('phone');
        });

        $roles = DB::table('STF_employee_roles')
            ->orderBy('id')
            ->get(['employee_id', 'role']);
        $firstByEmployee = [];
        foreach ($roles as $row) {
            $employeeId = (int) $row->employee_id;
            if (! isset($firstByEmployee[$employeeId])) {
                $firstByEmployee[$employeeId] = (string) $row->role;
            }
        }
        foreach ($firstByEmployee as $employeeId => $role) {
            DB::table('STF_employees')->where('id', $employeeId)->update(['role' => $role]);
        }

        Schema::table('STF_employees', function (Blueprint $table): void {
            $table->dropColumn('pin_hash');
        });

        Schema::dropIfExists('STF_employee_roles');
    }
};
