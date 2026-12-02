<?php

namespace App\Domain\Core\Production\Event;

final readonly class WorkUnitCuttingStarted
{
    public function __construct(
        public int $orderId,
        public string $unitId,
        public int $cutterStationId,
    ) {}
}
