<?php

namespace Database\Seeders;

use App\Infrastructure\Staff\Model\EmployeeModel;
use App\Infrastructure\Staff\Model\EmployeeRoleModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Тестовые сотрудники BO (роли + multi-role + PIN). Только non-production.
 */
class TestEmployeesSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $employees = [
            [
                'email' => 'owner@gangsters.test',
                'name' => 'Test Owner',
                'roles' => ['owner'],
                'branch_id' => null,
                'pin' => '1111',
                'is_active' => true,
            ],
            [
                'email' => 'admin@gangsters.test',
                'name' => 'Test Admin',
                'roles' => ['administrator'],
                'branch_id' => 1,
                'pin' => '2222',
                'is_active' => true,
            ],
            [
                'email' => 'kitchen@gangsters.test',
                'name' => 'Test Kitchen',
                'roles' => ['kitchen'],
                'branch_id' => 1,
                'pin' => '3333',
                'is_active' => true,
            ],
            [
                'email' => 'courier@gangsters.test',
                'name' => 'Test Courier',
                'roles' => ['courier'],
                'branch_id' => 1,
                'pin' => '4444',
                'is_active' => true,
            ],
            [
                'email' => 'inactive@gangsters.test',
                'name' => 'Test Inactive',
                'roles' => ['administrator'],
                'branch_id' => 1,
                'pin' => null,
                'is_active' => false,
            ],
            [
                'email' => 'multi@gangsters.test',
                'name' => 'Test Admin+Kitchen',
                'roles' => ['administrator', 'kitchen'],
                'branch_id' => 1,
                'pin' => '5555',
                'is_active' => true,
            ],
        ];

        foreach ($employees as $employee) {
            $row = EmployeeModel::query()->updateOrCreate(
                ['email' => $employee['email']],
                [
                    'name' => $employee['name'],
                    'branch_id' => $employee['branch_id'],
                    'is_active' => $employee['is_active'],
                    'phone' => null,
                    'password_hash' => Hash::make('password'),
                    'pin_hash' => $employee['pin'] !== null ? Hash::make($employee['pin']) : null,
                ],
            );

            EmployeeRoleModel::query()->where('employee_id', $row->id)->delete();
            foreach ($employee['roles'] as $role) {
                EmployeeRoleModel::query()->create([
                    'employee_id' => $row->id,
                    'role' => $role,
                ]);
            }
        }
    }
}
