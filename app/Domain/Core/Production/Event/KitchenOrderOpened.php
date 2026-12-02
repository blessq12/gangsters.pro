<?php

namespace App\Domain\Core\Production\Event;

/** Кухня открыта по заказу: единицы в Waiting. */
final readonly class KitchenOrderOpened
{
    public function __construct(
        public int $orderId,
        public int $branchId,
        public int $unitCount,
    ) {}
}
