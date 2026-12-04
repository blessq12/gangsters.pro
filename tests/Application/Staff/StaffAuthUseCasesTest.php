<?php

namespace Tests\Application\Staff;

use App\Application\Staff\Command\ChangeMyPasswordUseCase;
use App\Application\Staff\Command\LoginEmployeeUseCase;
use App\Application\Staff\Command\LoginPinUseCase;
use App\Application\Staff\Command\SaveEmployeeUseCase;
use App\Application\Staff\Command\SetEmployeePinUseCase;
use App\Application\Staff\Command\UpdateMyProfileUseCase;
use App\Application\Staff\DTO\ChangeMyPasswordDto;
use App\Application\Staff\DTO\LoginEmployeeDto;
use App\Application\Staff\DTO\LoginPinDto;
use App\Application\Staff\DTO\SaveEmployeeDto;
use App\Application\Staff\DTO\SetEmployeePinDto;
use App\Application\Staff\DTO\UpdateMyProfileDto;
use App\Application\Staff\Presenter\EmployeePresenter;
use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\InMemoryEmployeeRepository;

final class StaffAuthUseCasesTest extends TestCase
{
    public function test_email_login_возвращает_roles(): void
    {
        $repo = new InMemoryEmployeeRepository;
        $employee = Employee::restore(
            id: 10,
            name: 'Админ+Кухня',
            email: 'multi@test.local',
            phone: null,
            roles: [StaffRole::Administrator, StaffRole::Kitchen],
            passwordHash: password_hash('password', PASSWORD_DEFAULT),
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
        );
        $repo->save($employee);

        $useCase = new LoginEmployeeUseCase(
            $repo,
            new EmployeePresenter,
            static fn (int $id): string => 'token-'.$id,
        );

        $result = $useCase->execute(new LoginEmployeeDto(
            email: 'multi@test.local',
            password: 'password',
        ));

        $this->assertSame('token-10', $result['token']);
        $this->assertSame(['administrator', 'kitchen'], $result['employee']['roles']);
        $this->assertSame('administrator', $result['employee']['role']);
        $this->assertFalse($result['employee']['has_pin']);
    }

    public function test_set_pin_после_полного_login(): void
    {
        $repo = new InMemoryEmployeeRepository;
        $employee = Employee::restore(
            id: 11,
            name: 'Без PIN',
            email: 'nopin@test.local',
            phone: null,
            roles: [StaffRole::Administrator],
            passwordHash: 'hash',
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
        );
        $repo->save($employee);

        $useCase = new SetEmployeePinUseCase($repo, new EmployeePresenter);
        $result = $useCase->execute(new SetEmployeePinDto(
            employeeId: 11,
            pin: '1357',
            pinConfirmation: '1357',
        ));

        $this->assertTrue($result['has_pin']);
        $stored = $repo->findById(11);
        $this->assertNotNull($stored);
        $this->assertTrue($stored->hasPin());
        $this->assertTrue(password_verify('1357', (string) $stored->pinHash()));
    }

    public function test_два_сотрудника_могут_иметь_одинаковый_pin(): void
    {
        $repo = new InMemoryEmployeeRepository;
        $repo->save(Employee::restore(
            id: 31,
            name: 'A',
            email: 'a-pin@test.local',
            phone: null,
            roles: [StaffRole::Kitchen],
            passwordHash: 'hash',
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
        ));
        $repo->save(Employee::restore(
            id: 32,
            name: 'B',
            email: 'b-pin@test.local',
            phone: null,
            roles: [StaffRole::Kitchen],
            passwordHash: 'hash',
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
        ));

        $setPin = new SetEmployeePinUseCase($repo, new EmployeePresenter);
        $setPin->execute(new SetEmployeePinDto(employeeId: 31, pin: '9999', pinConfirmation: '9999'));
        $setPin->execute(new SetEmployeePinDto(employeeId: 32, pin: '9999', pinConfirmation: '9999'));

        $a = $repo->findById(31);
        $b = $repo->findById(32);
        $this->assertNotNull($a);
        $this->assertNotNull($b);
        $this->assertTrue(password_verify('9999', (string) $a->pinHash()));
        $this->assertTrue(password_verify('9999', (string) $b->pinHash()));

        $loginPin = new LoginPinUseCase(
            $repo,
            new EmployeePresenter,
            static fn (int $id): string => 't-'.$id,
        );
        $this->assertSame('t-31', $loginPin->execute(new LoginPinDto(employeeId: 31, pin: '9999'))['token']);
        $this->assertSame('t-32', $loginPin->execute(new LoginPinDto(employeeId: 32, pin: '9999'))['token']);
    }

    public function test_login_pin_успех_и_ошибки(): void
    {
        $repo = new InMemoryEmployeeRepository;
        $active = Employee::restore(
            id: 3,
            name: 'С PIN',
            email: 'pin@test.local',
            phone: null,
            roles: [StaffRole::Kitchen],
            passwordHash: 'hash',
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
            pinHash: password_hash('4242', PASSWORD_DEFAULT),
        );
        $inactive = Employee::restore(
            id: 4,
            name: 'Inactive',
            email: 'off@test.local',
            phone: null,
            roles: [StaffRole::Kitchen],
            passwordHash: 'hash',
            isActive: false,
            createdAt: new DateTimeImmutable,
            branchId: 1,
            pinHash: password_hash('4242', PASSWORD_DEFAULT),
        );
        $repo->save($active);
        $repo->save($inactive);

        $useCase = new LoginPinUseCase(
            $repo,
            new EmployeePresenter,
            static fn (int $id): string => 'pin-token-'.$id,
        );

        $ok = $useCase->execute(new LoginPinDto(employeeId: 3, pin: '4242'));
        $this->assertSame('pin-token-3', $ok['token']);
        $this->assertSame(['kitchen'], $ok['employee']['roles']);

        try {
            $useCase->execute(new LoginPinDto(employeeId: 3, pin: '0000'));
            $this->fail('ожидали ошибку PIN');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('Неверный PIN или аккаунт.', $e->getMessage());
        }

        try {
            $useCase->execute(new LoginPinDto(employeeId: 4, pin: '4242'));
            $this->fail('ожидали отказ inactive');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('Неверный PIN или аккаунт.', $e->getMessage());
        }
    }

    public function test_save_employee_multi_role_и_pin(): void
    {
        $repo = new InMemoryEmployeeRepository;
        $useCase = new SaveEmployeeUseCase($repo, new EmployeePresenter);

        $created = $useCase->execute(new SaveEmployeeDto(
            id: null,
            name: 'Мульти',
            email: 'save-multi@test.local',
            phone: null,
            roles: ['administrator', 'kitchen'],
            password: 'secret1',
            isActive: true,
            branchId: 2,
            pin: '9876',
        ));

        $this->assertTrue($created['created']);
        $this->assertSame(['administrator', 'kitchen'], $created['employee']['roles']);
        $this->assertTrue($created['employee']['has_pin']);

        $id = (int) $created['employee']['id'];
        $stored = $repo->findById($id);
        $this->assertNotNull($stored);
        $this->assertTrue($stored->hasRole(StaffRole::Administrator));
        $this->assertTrue($stored->hasRole(StaffRole::Kitchen));
        $this->assertTrue($stored->hasPin());
        $this->assertTrue(password_verify('9876', (string) $stored->pinHash()));
    }

    public function test_update_my_profile_только_имя_и_телефон(): void
    {
        $repo = new InMemoryEmployeeRepository;
        $employee = Employee::restore(
            id: 20,
            name: 'Было',
            email: 'self@test.local',
            phone: null,
            roles: [StaffRole::Kitchen],
            passwordHash: 'hash',
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
        );
        $repo->save($employee);

        $useCase = new UpdateMyProfileUseCase($repo, new EmployeePresenter);
        $result = $useCase->execute(new UpdateMyProfileDto(
            employeeId: 20,
            name: 'Стало',
            phone: '+79990001122',
        ));

        $this->assertSame('Стало', $result['employee']['name']);
        $this->assertSame('+79990001122', $result['employee']['phone']);
        $this->assertSame(['kitchen'], $result['employee']['roles']);
        $this->assertSame(1, $result['employee']['branch_id']);
        $this->assertSame('self@test.local', $result['employee']['email']);
    }

    public function test_change_my_password(): void
    {
        $repo = new InMemoryEmployeeRepository;
        $employee = Employee::restore(
            id: 21,
            name: 'Пароль',
            email: 'pwd@test.local',
            phone: null,
            roles: [StaffRole::Administrator],
            passwordHash: password_hash('oldpass', PASSWORD_DEFAULT),
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
        );
        $repo->save($employee);

        $useCase = new ChangeMyPasswordUseCase($repo);
        $useCase->execute(new ChangeMyPasswordDto(
            employeeId: 21,
            currentPassword: 'oldpass',
            newPassword: 'newpass',
            newPasswordConfirmation: 'newpass',
        ));

        $stored = $repo->findById(21);
        $this->assertNotNull($stored);
        $this->assertTrue(password_verify('newpass', $stored->passwordHash()));

        $this->expectException(\InvalidArgumentException::class);
        $useCase->execute(new ChangeMyPasswordDto(
            employeeId: 21,
            currentPassword: 'wrong',
            newPassword: 'xxxxxx',
            newPasswordConfirmation: 'xxxxxx',
        ));
    }

    public function test_active_role_acl_membership(): void
    {
        $employee = Employee::restore(
            id: 1,
            name: 'Мульти',
            email: 'acl@test.local',
            phone: null,
            roles: [StaffRole::Administrator, StaffRole::Kitchen],
            passwordHash: 'hash',
            isActive: true,
            createdAt: new DateTimeImmutable,
            branchId: 1,
        );

        $this->assertTrue($employee->hasRole(StaffRole::Administrator));
        $this->assertTrue($employee->hasRole(StaffRole::Kitchen));
        $this->assertFalse($employee->hasRole(StaffRole::Courier));

        $active = StaffRole::Administrator;
        $ruleRoles = ['kitchen'];
        $this->assertFalse(in_array($active->value, $ruleRoles, true));

        $activeKitchen = StaffRole::Kitchen;
        $this->assertTrue(in_array($activeKitchen->value, $ruleRoles, true));
        $this->assertTrue($employee->hasRole($activeKitchen));
    }
}
