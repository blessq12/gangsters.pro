<?php

namespace App\Infrastructure\Order\Listener;

use App\Domain\Core\Production\Event\AssemblyGateOpened;
use App\Domain\Core\Production\Event\CuttingGateOpened;

/**
 * OD-ORDER-MAP OPEN: to-be гейты намеренно НЕ двигают Order.
 * order_status_bridge (config) — заготовка; без неё INSTEAD = production NO-GO.
 * Маппинг гейтов→preparing/ready/packed здесь не реализован (не закрываем OD молча).
 */
final class NoOpOrderStatusOnToBeKitchenGates
{
    public function handle(CuttingGateOpened|AssemblyGateOpened $event): void
    {
        // явный no-op — OD-ORDER-MAP не закрыт
    }
}
