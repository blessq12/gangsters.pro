<?php

namespace App\Domain\Core\Order\Event;

final readonly class OrderCancelled
{
    public function __construct(
        public int $orderId,
        public string $fromStatus,
        public int $amountKopecks,
        public ?string $paymentMethod,
        public ?int $actorEmployeeId = null,
    ) {}
}
