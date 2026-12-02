<?php

namespace App\Infrastructure\Order\Listener;

use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Ticket completed → Order ready (OFF/PARALLEL). INSTEAD — skip (OD-ORDER-MAP).
 */
final class MarkOrderReadyOnKitchenTicketCompleted
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly KitchenToBeFlag $flag,
    ) {}

    public function handle(KitchenTicketCompleted $event): void
    {
        if (! $this->flag->runsTicketFlow()) {
            return;
        }

        $order = $this->orders->findById($event->orderId);
        if ($order === null) {
            return;
        }

        $order->markReady();
        $this->orders->save($order);
    }
}
