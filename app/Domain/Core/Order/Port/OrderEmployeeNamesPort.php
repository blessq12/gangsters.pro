<?php

namespace App\Domain\Core\Order\Port;

/**
 * Имена/роли сотрудников для заметок заказа. Order Domain не импортирует Staff.
 *
 * @phpstan-type OrderEmployeeAuthorSnapshot array{name: string, role: string|null}
 */
interface OrderEmployeeNamesPort
{
    /**
     * @param  list<int>  $ids
     * @return array<int, OrderEmployeeAuthorSnapshot> keyed by employee id
     */
    public function findAuthorsByIds(array $ids): array;
}
