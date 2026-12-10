<?php

namespace App\Infrastructure\Analytics\Listener;

use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;

/**
 * OrderStatusChanged → append-only fact для Analytics (read-side).
 */
final class RecordOrderTransitionOnStatusChanged
{
    public function __construct(
        private readonly OrderTransitionFactRepository $transitions,
    ) {}

    public function handle(OrderStatusChanged $event): void
    {
        $this->transitions->record(
            orderId: $event->orderId,
            fromStatus: $event->fromStatus,
            toStatus: $event->status,
            occurredAt: $event->occurredAt,
        );
    }
}
