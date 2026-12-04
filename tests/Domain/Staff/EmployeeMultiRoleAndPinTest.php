<?php

namespace Tests\Domain\Staff;

use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use PHPUnit\Framework\TestCase;

final class EmployeeMultiRoleAndPinTest extends TestCase
{
    public function test_hire_принимает_несколько_ролей_и_сортирует(): void
    {
        $employee = Employee::hire(
            name: 'Мульти',
            email: 'multi@test.local',
            phone: null,
            roles: [StaffRole::Kitchen, StaffRole::Administrator],
            passwordHash: 'hash',
            branchId: 1,
        );

        $this->assertSame(
            [StaffRole::Administrator, StaffRole::Kitchen],
            $employee->roles(),
        );
        $this->assertTrue($employee->hasRole(StaffRole::Administrator));
        $this->assertTrue($employee->hasRole(StaffRole::Kitchen));
        $this->assertFalse($employee->hasRole(StaffRole::Courier));
    }

    public function test_hire_kitchen_без_филиала_запрещён(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Employee::hire(
            name: 'Кухня',
            email: 'k@test.local',
            phone: null,
            roles: [StaffRole::Kitchen],
            passwordHash: 'hash',
            branchId: null,
        );
    }

    public function test_replace_roles_требует_филиал_для_courier(): void
    {
        $employee = Employee::hire(
            name: 'Админ',
            email: 'a@test.local',
            phone: null,
            roles: [StaffRole::Administrator],
            passwordHash: 'hash',
            branchId: null,
        );

        $this->expectException(\InvalidArgumentException::class);
        $employee->replaceRoles([StaffRole::Courier]);
    }

    public function test_pin_hash_и_clear(): void
    {
        $employee = Employee::hire(
            name: 'С PIN',
            email: 'p@test.local',
            phone: null,
            roles: [StaffRole::Owner],
            passwordHash: 'hash',
            pinHash: password_hash('1234', PASSWORD_DEFAULT),
        );

        $this->assertTrue($employee->hasPin());
        $employee->clearPin();
        $this->assertFalse($employee->hasPin());
        $this->assertNull($employee->pinHash());
    }

    public function test_hire_без_ролей_запрещён(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Employee::hire(
            name: 'Пустой',
            email: 'e@test.local',
            phone: null,
            roles: [],
            passwordHash: 'hash',
        );
    }
}
