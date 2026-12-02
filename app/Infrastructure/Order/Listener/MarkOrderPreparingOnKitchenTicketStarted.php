<?php

namespace App\Infrastructure\Order\Listener;

use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Production стартовала тикет → Order в preparing (OFF/PARALLEL). INSTEAD — skip.
 */
final class MarkOrderPreparingOnKitchenTicketStarted
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly KitchenToBeFlag $flag,
    ) {}

    public function handle(KitchenTicketStarted $event): void
    {
        if (! $this->flag->runsTicketFlow()) {
            return;
        }

        $order = $this->orders->findById($event->orderId);
        if ($order === null) {
            return;
        }

        $order->startPreparing();
        $this->orders->save($order);
    }
}
