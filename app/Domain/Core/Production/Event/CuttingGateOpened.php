<?php

namespace App\Domain\Core\Production\Event;

/** CuttingGate открыт (все активные Ordinary ≥ Cooked). */
final readonly class CuttingGateOpened
{
    public function __construct(
        public int $orderId,
    ) {}
}
