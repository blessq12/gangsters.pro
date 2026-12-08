<?php

use App\Domain\Supporting\Staff\Entity\Employee;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use App\Domain\Supporting\Staff\Repository\EmployeeRepository;
use App\Infrastructure\Client\Model\ClientModel;
use App\Infrastructure\Staff\Model\EmployeeModel;
use Illuminate\Support\Facades\Broadcast;

/**
 * Staff private-каналы branch.{id}.{kind}.
 *
 * Целевая матрица (active role / X-Backoffice-Role) — зеркало FE channelKindsForRole:
 * - ops:      administrator, owner   (order.placed и прочий admin/ops; packing screens)
 * - kitchen:  kitchen only           (order.confirmed.kitchen и kitchen-only)
 * - delivery: courier only
 * - notes:    administrator, owner, kitchen, courier
 *
 * Без кросс-допуска admin→kitchen / kitchen→ops / owner→kitchen|delivery.
 *
 * @param  list<string>  $allowedRoles
 */
if (! function_exists('backofficeCanJoinOpsChannel')) {
function backofficeCanJoinOpsChannel(
    EmployeeModel $user,
    int $branchId,
    array $allowedRoles,
): bool {
    if ($branchId < 1) {
        return false;
    }

    /** @var EmployeeRepository $employees */
    $employees = app(EmployeeRepository::class);
    $employee = $employees->findById((int) $user->id);
    if (! $employee instanceof Employee || ! $employee->isActive()) {
        return false;
    }

    $ownedBranch = $employee->branchId();
    $isOwner = $employee->hasRole(StaffRole::Owner);
    if ($ownedBranch !== null && $ownedBranch !== $branchId) {
        return false;
    }
    if ($ownedBranch === null && ! $isOwner) {
        return false;
    }

    $headerRole = trim((string) request()->header('X-Backoffice-Role', ''));
    if ($headerRole !== '') {
        $active = StaffRole::tryFrom($headerRole);
        if (! $active instanceof StaffRole || ! $employee->hasRole($active)) {
            return false;
        }

        return in_array($active->value, $allowedRoles, true);
    }

    foreach ($employee->roles() as $role) {
        if (in_array($role->value, $allowedRoles, true)) {
            return true;
        }
    }

    return false;
}
}

Broadcast::channel('branch.{branchId}.ops', function (EmployeeModel $user, int $branchId) {
    return backofficeCanJoinOpsChannel($user, $branchId, [
        StaffRole::Administrator->value,
        StaffRole::Owner->value,
    ]);
});

Broadcast::channel('branch.{branchId}.kitchen', function (EmployeeModel $user, int $branchId) {
    return backofficeCanJoinOpsChannel($user, $branchId, [
        StaffRole::Kitchen->value,
    ]);
});

Broadcast::channel('branch.{branchId}.delivery', function (EmployeeModel $user, int $branchId) {
    return backofficeCanJoinOpsChannel($user, $branchId, [
        StaffRole::Courier->value,
    ]);
});

Broadcast::channel('branch.{branchId}.notes', function (EmployeeModel $user, int $branchId) {
    return backofficeCanJoinOpsChannel($user, $branchId, [
        StaffRole::Administrator->value,
        StaffRole::Owner->value,
        StaffRole::Kitchen->value,
        StaffRole::Courier->value,
    ]);
});

Broadcast::channel('client.{clientId}', function ($user, int $clientId) {
    return $user instanceof ClientModel
        && (int) $user->id === $clientId
        && $clientId > 0;
});
