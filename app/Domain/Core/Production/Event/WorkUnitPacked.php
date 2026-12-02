<?php

namespace App\Domain\Core\Production\Event;

final readonly class WorkUnitPacked
{
    public function __construct(
        public int $orderId,
        public string $unitId,
    ) {}
}
