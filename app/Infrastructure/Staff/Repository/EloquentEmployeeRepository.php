<?php

namespace App\Infrastructure\Staff\Repository;

use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;
use App\Infrastructure\Staff\Model\EmployeeModel;
use App\Infrastructure\Staff\Model\EmployeeRoleModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentEmployeeRepository implements EmployeeRepository
{
    public function save(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            $row = $employee->hasId()
                ? EmployeeModel::query()->find($employee->id())
                : new EmployeeModel;

            if (! $row instanceof EmployeeModel) {
                throw new \InvalidArgumentException('Сотрудник не найден.');
            }

            $row->name = $employee->name();
            $row->email = $employee->email();
            $row->phone = $employee->phone();
            $row->branch_id = $employee->branchId();
            $row->is_active = $employee->isActive();
            $row->password_hash = $employee->passwordHash();
            $row->pin_hash = $employee->pinHash();
            $row->save();

            if (! $employee->hasId()) {
                $employee->assignId((int) $row->id);
            }

            $employeeId = $employee->id();
            EmployeeRoleModel::query()->where('employee_id', $employeeId)->delete();
            foreach ($employee->roles() as $role) {
                EmployeeRoleModel::query()->create([
                    'employee_id' => $employeeId,
                    'role' => $role->value,
                ]);
            }
        });
    }

    public function findById(int $id): ?Employee
    {
        $row = EmployeeModel::query()->with('roleRows')->find($id);

        return $row instanceof EmployeeModel ? $this->map($row) : null;
    }

    public function findByEmail(string $email): ?Employee
    {
        $row = EmployeeModel::query()->with('roleRows')->where('email', trim($email))->first();

        return $row instanceof EmployeeModel ? $this->map($row) : null;
    }

    public function list(?StaffRole $role = null, ?bool $isActive = null, ?int $branchId = null): array
    {
        return $this->listPage(0, max(1, $this->count($role, $isActive, $branchId)), $role, $isActive, $branchId);
    }

    public function listPage(
        int $offset,
        int $limit,
        ?StaffRole $role = null,
        ?bool $isActive = null,
        ?int $branchId = null,
    ): array {
        return $this->filteredQuery($role, $isActive, $branchId)
            ->with('roleRows')
            ->offset(max(0, $offset))
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (EmployeeModel $row): Employee => $this->map($row))
            ->all();
    }

    public function count(?StaffRole $role = null, ?bool $isActive = null, ?int $branchId = null): int
    {
        return (int) $this->filteredQuery($role, $isActive, $branchId)->count();
    }

    /**
     * @return Builder<EmployeeModel>
     */
    private function filteredQuery(
        ?StaffRole $role = null,
        ?bool $isActive = null,
        ?int $branchId = null,
    ): Builder {
        /** @var Builder<EmployeeModel> $query */
        $query = EmployeeModel::query()->orderBy('id');

        if ($role instanceof StaffRole) {
            $query->whereHas('roleRows', function (Builder $roles) use ($role): void {
                $roles->where('role', $role->value);
            });
        }
        if ($isActive !== null) {
            $query->where('is_active', $isActive);
        }
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query;
    }

    private function map(EmployeeModel $row): Employee
    {
        $roles = [];
        foreach ($row->roleRows as $roleRow) {
            if (! $roleRow instanceof EmployeeRoleModel) {
                continue;
            }
            $parsed = StaffRole::tryFrom((string) $roleRow->role);
            if ($parsed instanceof StaffRole) {
                $roles[] = $parsed;
            }
        }
        if ($roles === []) {
            $roles[] = StaffRole::Administrator;
        }

        return Employee::restore(
            id: (int) $row->id,
            name: (string) $row->name,
            email: (string) $row->email,
            phone: $row->phone !== null && $row->phone !== '' ? (string) $row->phone : null,
            roles: $roles,
            passwordHash: (string) $row->password_hash,
            isActive: (bool) $row->is_active,
            createdAt: $row->created_at?->toDateTimeImmutable() ?? new DateTimeImmutable,
            branchId: $row->branch_id !== null ? (int) $row->branch_id : null,
            pinHash: $row->pin_hash !== null && $row->pin_hash !== '' ? (string) $row->pin_hash : null,
        );
    }
}
