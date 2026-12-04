<?php

namespace App\Application\Staff\Command;

use App\Application\Staff\DTO\SaveEmployeeDto;
use App\Application\Staff\Presenter\EmployeePresenter;
use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;

final class SaveEmployeeUseCase
{
    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly EmployeePresenter $presenter,
    ) {}

    /**
     * @return array{employee: array<string, mixed>, created: bool}
     */
    public function execute(SaveEmployeeDto $dto): array
    {
        $name = trim($dto->name);
        $email = trim($dto->email);
        $phone = $this->nullable($dto->phone);

        if ($name === '') {
            throw new \InvalidArgumentException('Имя обязательно.');
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Некорректный email.');
        }

        $roles = $this->parseRoles($dto->roles);

        $branchId = $dto->branchId;
        if ($branchId !== null && $branchId < 1) {
            throw new \InvalidArgumentException('Некорректный филиал.');
        }

        foreach ($roles as $role) {
            if (
                ($role === StaffRole::Kitchen || $role === StaffRole::Courier)
                && $branchId === null
            ) {
                throw new \InvalidArgumentException('Для ролей kitchen и courier нужен филиал.');
            }
        }

        if ($dto->id === null) {
            return $this->create($name, $email, $phone, $roles, $branchId, $dto);
        }

        return $this->update($dto->id, $name, $email, $phone, $roles, $branchId, $dto);
    }

    /**
     * @param  list<StaffRole>  $roles
     * @return array{employee: array<string, mixed>, created: bool}
     */
    private function create(
        string $name,
        string $email,
        ?string $phone,
        array $roles,
        ?int $branchId,
        SaveEmployeeDto $dto,
    ): array {
        $password = (string) ($dto->password ?? '');
        if (strlen($password) < 6) {
            throw new \InvalidArgumentException('Пароль должен быть не короче 6 символов.');
        }

        if ($this->employees->findByEmail($email) !== null) {
            throw new \InvalidArgumentException('Сотрудник с таким email уже существует.');
        }

        $pinHash = $this->resolvePinHashForCreate($dto, $branchId);

        $employee = Employee::hire(
            name: $name,
            email: $email,
            phone: $phone,
            roles: $roles,
            passwordHash: password_hash($password, PASSWORD_DEFAULT),
            branchId: $branchId,
            pinHash: $pinHash,
        );

        if ($dto->isActive === false) {
            $employee->deactivate();
        }

        $this->employees->save($employee);

        return [
            'employee' => $this->presenter->present($employee),
            'created' => true,
        ];
    }

    /**
     * @param  list<StaffRole>  $roles
     * @return array{employee: array<string, mixed>, created: bool}
     */
    private function update(
        int $id,
        string $name,
        string $email,
        ?string $phone,
        array $roles,
        ?int $branchId,
        SaveEmployeeDto $dto,
    ): array {
        $existing = $this->employees->findById($id);
        if ($existing === null) {
            throw new \InvalidArgumentException('Сотрудник не найден.');
        }

        $other = $this->employees->findByEmail($email);
        if ($other !== null && $other->id() !== $id) {
            throw new \InvalidArgumentException('Сотрудник с таким email уже существует.');
        }

        $passwordHash = $existing->passwordHash();
        if ($dto->password !== null && trim($dto->password) !== '') {
            if (strlen($dto->password) < 6) {
                throw new \InvalidArgumentException('Пароль должен быть не короче 6 символов.');
            }
            $passwordHash = password_hash($dto->password, PASSWORD_DEFAULT);
        }

        $pinHash = $this->resolvePinHashForUpdate($existing, $dto, $branchId);
        $isActive = $dto->isActive ?? $existing->isActive();

        $employee = Employee::restore(
            id: $id,
            name: $name,
            email: $email,
            phone: $phone,
            roles: $roles,
            passwordHash: $passwordHash,
            isActive: $isActive,
            createdAt: $existing->createdAt(),
            branchId: $branchId,
            pinHash: $pinHash,
        );

        $this->employees->save($employee);

        return [
            'employee' => $this->presenter->present($employee),
            'created' => false,
        ];
    }

    /**
     * @param  list<string>  $raw
     * @return list<StaffRole>
     */
    private function parseRoles(array $raw): array
    {
        if ($raw === []) {
            throw new \InvalidArgumentException('Нужна хотя бы одна роль.');
        }

        $roles = [];
        foreach ($raw as $value) {
            $role = StaffRole::tryFrom(trim((string) $value));
            if (! $role instanceof StaffRole) {
                throw new \InvalidArgumentException('Некорректная роль.');
            }
            $roles[] = $role;
        }

        return $roles;
    }

    private function resolvePinHashForCreate(SaveEmployeeDto $dto, ?int $branchId): ?string
    {
        $pin = trim((string) ($dto->pin ?? ''));
        if ($pin === '') {
            return null;
        }

        $this->assertValidPin($pin);

        return password_hash($pin, PASSWORD_DEFAULT);
    }

    private function resolvePinHashForUpdate(Employee $existing, SaveEmployeeDto $dto, ?int $branchId): ?string
    {
        if ($dto->clearPin) {
            return null;
        }

        $pin = trim((string) ($dto->pin ?? ''));
        if ($pin === '') {
            return $existing->pinHash();
        }

        $this->assertValidPin($pin);

        return password_hash($pin, PASSWORD_DEFAULT);
    }

    private function assertValidPin(string $pin): void
    {
        if (! preg_match('/^\d{4,6}$/', $pin)) {
            throw new \InvalidArgumentException('PIN должен быть 4–6 цифр.');
        }
    }

    private function nullable(?string $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
}
