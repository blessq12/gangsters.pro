<?php

namespace App\Infrastructure\Order\Adapter;

use App\Domain\Core\Order\Port\OrderEmployeeNamesPort;
use App\Domain\Supporting\Staff\Enum\StaffRole;
use App\Infrastructure\Staff\Model\EmployeeModel;

/**
 * ACL: Order читает имена авторов заметок через Staff model в Infrastructure.
 */
final class EloquentOrderEmployeeNamesPort implements OrderEmployeeNamesPort
{
    public function findAuthorsByIds(array $ids): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));
        if ($normalized === []) {
            return [];
        }

        $map = [];
        $rows = EmployeeModel::query()
            ->whereIn('id', $normalized)
            ->get(['id', 'name', 'role']);

        foreach ($rows as $row) {
            $role = StaffRole::tryFrom((string) $row->role);
            $map[(int) $row->id] = [
                'name' => trim((string) $row->name),
                'role' => $role?->value,
            ];
        }

        return $map;
    }
}
