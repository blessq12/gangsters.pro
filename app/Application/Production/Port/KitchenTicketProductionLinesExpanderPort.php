<?php

namespace App\Application\Production\Port;

use App\Domain\Core\Production\ValueObject\KitchenTicketLine;

interface KitchenTicketProductionLinesExpanderPort
{
    /**
     * @param  list<array{product_id: int, name: string, quantity: int, is_hot?: bool, line_type?: string}>  $snapshots
     * @return list<KitchenTicketLine>
     */
    public function expand(int $branchId, array $snapshots): array;
}
