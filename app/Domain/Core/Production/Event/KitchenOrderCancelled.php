<?php

namespace App\Domain\Core\Production\Event;

final readonly class KitchenOrderCancelled
{
    public function __construct(
        public int $orderId,
    ) {}
}
