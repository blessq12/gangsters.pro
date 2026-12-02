<?php

namespace App\Domain\Core\Production\Event;

/** Скелет resync: состав единиц пересобран (детали OD-RESYNC открыты). */
final readonly class KitchenOrderResynced
{
    public function __construct(
        public int $orderId,
        public int $unitCount,
    ) {}
}
