<?php

namespace App\Infrastructure\Analytics\Listener;

use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use Illuminate\Support\Facades\Log;
use Throwable;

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
        try {
            $this->transitions->record(
                orderId: $event->orderId,
                fromStatus: $event->fromStatus,
                toStatus: $event->status,
                occurredAt: $event->occurredAt,
            );
        } catch (Throwable $e) {
            Log::error('analytics.order_transition_fact_failed', [
                'order_id' => $event->orderId,
                'from_status' => $event->fromStatus,
                'to_status' => $event->status,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
