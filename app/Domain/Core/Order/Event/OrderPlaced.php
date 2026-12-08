<?php

namespace App\Domain\Core\Order\Event;

use DateTimeImmutable;

/**
 * Заказ оформлен и получил id (после markPlaced).
 */
final readonly class OrderPlaced
{
    public function __construct(
        public int $orderId,
        public int $branchId,
        public string $status,
        public DateTimeImmutable $occurredAt,
        public ?int $actorEmployeeId = null,
    ) {}
}
