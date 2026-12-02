<?php

namespace App\Application\Production\Kitchen\DTO;

final readonly class MarkWorkUnitCookedDto
{
    public function __construct(
        public int $orderId,
        public string $unitId,
        public int $stationId,
    ) {}
}
