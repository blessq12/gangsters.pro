<?php

namespace App\Application\Staff\Command;

use App\Application\Staff\DTO\SetEmployeePinDto;
use App\Application\Staff\Presenter\EmployeePresenter;
use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;

final class SetEmployeePinUseCase
{
    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly EmployeePresenter $presenter,
    ) {}

    /**
     * @return array{has_pin: bool, employee: array<string, mixed>}
     */
    public function execute(SetEmployeePinDto $dto): array
    {
        $pin = trim($dto->pin);
        $confirmation = trim($dto->pinConfirmation);

        if (! preg_match('/^\d{4,6}$/', $pin)) {
            throw new \InvalidArgumentException('PIN должен быть 4–6 цифр.');
        }

        if ($pin !== $confirmation) {
            throw new \InvalidArgumentException('PIN и подтверждение не совпадают.');
        }

        $employee = $this->employees->findById($dto->employeeId);
        if (! $employee instanceof Employee || ! $employee->isActive()) {
            throw new \InvalidArgumentException('Сотрудник не найден.');
        }

        $employee->changePin(password_hash($pin, PASSWORD_DEFAULT));
        $this->employees->save($employee);

        $presented = $this->presenter->present($employee);

        return [
            'has_pin' => true,
            'employee' => $presented,
        ];
    }
}
