<?php

namespace App\Application\Staff\Command;

use App\Application\Staff\DTO\UpdateMyProfileDto;
use App\Application\Staff\Presenter\EmployeePresenter;
use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;

final class UpdateMyProfileUseCase
{
    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly EmployeePresenter $presenter,
    ) {}

    /**
     * @return array{employee: array<string, mixed>}
     */
    public function execute(UpdateMyProfileDto $dto): array
    {
        $employee = $this->employees->findById($dto->employeeId);
        if (! $employee instanceof Employee || ! $employee->isActive()) {
            throw new \InvalidArgumentException('Сотрудник не найден.');
        }

        $employee->rename($dto->name);
        $employee->changePhone($dto->phone);
        $this->employees->save($employee);

        return [
            'employee' => $this->presenter->present($employee),
        ];
    }
}
