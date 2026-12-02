<?php

namespace App\Application\Production\Kitchen\DTO;

final readonly class MarkWorkUnitPackedDto
{
    public function __construct(
        public int $orderId,
        public string $unitId,
        public int $cutterStationId,
    ) {}
}
