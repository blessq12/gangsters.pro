<?php

namespace App\Application\Shared\ActivityLog;

/**
 * Резолв автора ActivityLog при записи (не на read-side).
 *
 * @phpstan-type ResolvedActor array{
 *     type: string,
 *     id: int,
 *     name: string|null,
 *     label: string
 * }
 */
interface ActivityActorResolver
{
    /**
     * @param  list<string>  $preferRoles  приоритет ролей (StaffRole values)
     * @return ResolvedActor|null
     */
    public function resolveEmployee(?int $employeeId, array $preferRoles = []): ?array;

    public function client(): array;

    public function system(): array;
}
