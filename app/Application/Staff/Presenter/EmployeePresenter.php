<?php

namespace App\Application\Staff\Presenter;

use App\Domain\Supporting\Staff\Entity\Employee;

final class EmployeePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Employee $employee): array
    {
        $roles = array_map(
            static fn ($role): string => $role->value,
            $employee->roles(),
        );

        return [
            'id' => $employee->hasId() ? $employee->id() : null,
            'name' => $employee->name(),
            'email' => $employee->email(),
            'phone' => $employee->phone(),
            'roles' => $roles,
            'role' => $roles[0] ?? null,
            'branch_id' => $employee->branchId(),
            'is_active' => $employee->isActive(),
            'has_pin' => $employee->hasPin(),
            'created_at' => $employee->createdAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @param  list<Employee>  $employees
     * @return list<array<string, mixed>>
     */
    public function presentList(array $employees): array
    {
        $result = [];
        foreach ($employees as $employee) {
            $result[] = $this->present($employee);
        }

        return $result;
    }

}
