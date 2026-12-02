<?php

namespace App\Infrastructure\Order\Listener;

use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Все линии тикета packed → Order packed (OFF/PARALLEL). INSTEAD — skip.
 */
final class MarkOrderPackedOnKitchenTicketFullyPacked
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly KitchenToBeFlag $flag,
    ) {}

    public function handle(KitchenTicketLinePacked $event): void
    {
        if (! $this->flag->runsTicketFlow()) {
            return;
        }

        if (! $event->allLinesPacked) {
            return;
        }

        $order = $this->orders->findById($event->orderId);
        if ($order === null) {
            return;
        }

        $order->markPacked();
        $this->orders->save($order);
    }
}
