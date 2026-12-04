<?php

namespace Tests\Application\Core\Support;

use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;

final class InMemoryEmployeeRepository implements EmployeeRepository
{
    /** @var array<int, Employee> */
    private array $employees = [];

    private int $nextId = 1;

    public function save(Employee $employee): void
    {
        if (! $employee->hasId()) {
            $employee->assignId($this->nextId);
            $this->nextId++;
        }

        $this->employees[$employee->id()] = $employee;
        $this->nextId = max($this->nextId, $employee->id() + 1);
    }

    public function findById(int $id): ?Employee
    {
        return $this->employees[$id] ?? null;
    }

    public function findByEmail(string $email): ?Employee
    {
        foreach ($this->employees as $employee) {
            if ($employee->email() === $email) {
                return $employee;
            }
        }

        return null;
    }

    public function list(?StaffRole $role = null, ?bool $isActive = null, ?int $branchId = null): array
    {
        return array_values(array_filter(
            $this->employees,
            static function (Employee $employee) use ($role, $isActive, $branchId): bool {
                if ($role !== null && ! $employee->hasRole($role)) {
                    return false;
                }
                if ($isActive !== null && $employee->isActive() !== $isActive) {
                    return false;
                }
                if ($branchId !== null && $employee->branchId() !== $branchId) {
                    return false;
                }

                return true;
            },
        ));
    }

    public function listPage(
        int $offset,
        int $limit,
        ?StaffRole $role = null,
        ?bool $isActive = null,
        ?int $branchId = null,
    ): array {
        return array_slice($this->list($role, $isActive, $branchId), $offset, $limit);
    }

    public function count(?StaffRole $role = null, ?bool $isActive = null, ?int $branchId = null): int
    {
        return count($this->list($role, $isActive, $branchId));
    }
}
