<?php

namespace App\Application\Staff\Command;

use App\Application\Staff\DTO\ChangeMyPasswordDto;
use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;

final class ChangeMyPasswordUseCase
{
    public function __construct(
        private readonly EmployeeRepository $employees,
    ) {}

    /**
     * @return array{ok: true}
     */
    public function execute(ChangeMyPasswordDto $dto): array
    {
        $employee = $this->employees->findById($dto->employeeId);
        if (! $employee instanceof Employee || ! $employee->isActive()) {
            throw new \InvalidArgumentException('Сотрудник не найден.');
        }

        if (! password_verify($dto->currentPassword, $employee->passwordHash())) {
            throw new \InvalidArgumentException('Неверный текущий пароль.');
        }

        $newPassword = $dto->newPassword;
        if (strlen($newPassword) < 6) {
            throw new \InvalidArgumentException('Новый пароль должен быть не короче 6 символов.');
        }

        if ($newPassword !== $dto->newPasswordConfirmation) {
            throw new \InvalidArgumentException('Пароль и подтверждение не совпадают.');
        }

        $employee->changePassword(password_hash($newPassword, PASSWORD_DEFAULT));
        $this->employees->save($employee);

        return ['ok' => true];
    }
}
