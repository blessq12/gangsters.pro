<?php

namespace App\Domain\Core\Production\Event;

/** Уход со станции готовки: Assigned → Waiting. */
final readonly class StationLeftUnitsReturned
{
    /**
     * @param  list<string>  $unitIds
     */
    public function __construct(
        public int $orderId,
        public int $stationId,
        public array $unitIds,
    ) {}
}
