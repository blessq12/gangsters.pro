<?php

namespace App\Application\Production\Kitchen\DTO;

final readonly class ReleaseStationDto
{
    public function __construct(
        public int $branchId,
        public int $stationId,
    ) {}
}
