<?php

namespace App\Domain\Core\Order\Event;

/**
 * Факт смены статуса заказа (для client realtime и прочих read-side).
 */
final readonly class OrderStatusChanged
{
    public function __construct(
        public int $orderId,
        public ?int $clientId,
        public string $status,
        public string $fromStatus,
        public string $number,
    ) {}
}
