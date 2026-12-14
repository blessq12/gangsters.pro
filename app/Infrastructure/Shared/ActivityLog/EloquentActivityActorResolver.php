<?php

namespace App\Infrastructure\Shared\ActivityLog;

use App\Application\Shared\ActivityLog\ActivityActorResolver;
use App\Application\Shared\ActivityLog\ActivityEntry;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use App\Infrastructure\Staff\Model\EmployeeModel;

final class EloquentActivityActorResolver implements ActivityActorResolver
{
    public function resolveEmployee(?int $employeeId, array $preferRoles = []): ?array
    {
        if ($employeeId === null || $employeeId < 1) {
            return null;
        }

        $row = EmployeeModel::query()
            ->with('roleRows')
            ->find($employeeId);
        if (! $row instanceof EmployeeModel) {
            return [
                'type' => ActivityEntry::ACTOR_ADMINISTRATOR,
                'id' => $employeeId,
                'name' => null,
                'label' => ActivityEntry::actorLabel(ActivityEntry::ACTOR_ADMINISTRATOR),
            ];
        }

        $roles = [];
        foreach ($row->roleRows as $roleRow) {
            $parsed = StaffRole::tryFrom((string) $roleRow->role);
            if ($parsed instanceof StaffRole) {
                $roles[] = $parsed->value;
            }
        }

        $type = $this->pickType($roles, $preferRoles);
        $name = trim((string) $row->name);
        if ($name === '') {
            $name = null;
        }

        return [
            'type' => $type,
            'id' => $employeeId,
            'name' => $name,
            'label' => ActivityEntry::actorLabel($type),
        ];
    }

    public function client(): array
    {
        return [
            'type' => ActivityEntry::ACTOR_CLIENT,
            'id' => 0,
            'name' => null,
            'label' => ActivityEntry::actorLabel(ActivityEntry::ACTOR_CLIENT),
        ];
    }

    public function system(): array
    {
        return [
            'type' => ActivityEntry::ACTOR_SYSTEM,
            'id' => 0,
            'name' => null,
            'label' => ActivityEntry::actorLabel(ActivityEntry::ACTOR_SYSTEM),
        ];
    }

    /**
     * @param  list<string>  $roles
     * @param  list<string>  $preferRoles
     */
    private function pickType(array $roles, array $preferRoles): string
    {
        foreach ($preferRoles as $prefer) {
            if (in_array($prefer, $roles, true)) {
                return $this->mapStaffRole($prefer);
            }
        }

        foreach ([
            StaffRole::Administrator->value,
            StaffRole::Owner->value,
            StaffRole::Kitchen->value,
            StaffRole::Courier->value,
        ] as $fallback) {
            if (in_array($fallback, $roles, true)) {
                return $this->mapStaffRole($fallback);
            }
        }

        return ActivityEntry::ACTOR_ADMINISTRATOR;
    }

    private function mapStaffRole(string $role): string
    {
        return match ($role) {
            StaffRole::Administrator->value => ActivityEntry::ACTOR_ADMINISTRATOR,
            StaffRole::Owner->value => ActivityEntry::ACTOR_OWNER,
            StaffRole::Kitchen->value => ActivityEntry::ACTOR_KITCHEN,
            StaffRole::Courier->value => ActivityEntry::ACTOR_COURIER,
            default => ActivityEntry::ACTOR_ADMINISTRATOR,
        };
    }
}
