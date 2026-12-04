<?php

namespace App\Application\Staff\Command;

use App\Application\Staff\DTO\LoginPinDto;
use App\Application\Staff\Presenter\EmployeePresenter;
use App\Application\Staff\Support\EmployeeAccessToken;
use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;

final class LoginPinUseCase
{
    private const FAIL_MESSAGE = 'Неверный PIN или аккаунт.';

    /** @param  (\Closure(int): string)|null  $issueToken */
    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly EmployeePresenter $presenter,
        private readonly ?\Closure $issueToken = null,
    ) {}

    /**
     * @return array{token: string, employee: array<string, mixed>}
     */
    public function execute(LoginPinDto $dto): array
    {
        if ($dto->employeeId < 1 || ! preg_match('/^\d{4,6}$/', $dto->pin)) {
            throw new \InvalidArgumentException(self::FAIL_MESSAGE);
        }

        $employee = $this->employees->findById($dto->employeeId);
        if (! $employee instanceof Employee || ! $employee->isActive() || ! $employee->hasPin()) {
            throw new \InvalidArgumentException(self::FAIL_MESSAGE);
        }

        $hash = $employee->pinHash();
        if ($hash === null || ! password_verify($dto->pin, $hash)) {
            throw new \InvalidArgumentException(self::FAIL_MESSAGE);
        }

        $issuer = $this->issueToken ?? static fn (int $id): string => EmployeeAccessToken::issue($id);

        return [
            'token' => $issuer($employee->id()),
            'employee' => $this->presenter->present($employee),
        ];
    }
}
