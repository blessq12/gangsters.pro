<?php

namespace App\Application\Production\Port;

use App\Domain\Core\Production\ValueObject\KitchenTicketLine;

interface KitchenTicketProductionLinesExpanderPort
{
    /**
     * Кухонные линии (без complement).
     *
     * @param  list<array{product_id: int, name: string, quantity: int, is_hot?: bool, line_type?: string, size_code?: string|null, size_label?: string|null}>  $snapshots
     * @return list<KitchenTicketLine>
     */
    public function expand(int $branchId, array $snapshots): array;

    /**
     * Комплектные → pack-only (сразу done, не в hot/cold).
     *
     * @param  list<array{product_id: int, name: string, quantity: int, line_type?: string, size_code?: string|null, size_label?: string|null}>  $snapshots
     * @return list<KitchenTicketLine>
     */
    public function packOnlyComplements(array $snapshots): array;
}
