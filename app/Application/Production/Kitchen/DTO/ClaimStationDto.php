<?php

namespace App\Application\Production\Kitchen\DTO;

use App\Domain\Core\Production\Enum\StationCategory;

final readonly class ClaimStationDto
{
    public function __construct(
        public int $branchId,
        public int $stationId,
        public StationCategory $category,
        public string $accountNumber,
    ) {}
}
