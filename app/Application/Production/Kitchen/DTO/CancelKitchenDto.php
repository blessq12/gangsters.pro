<?php

namespace App\Application\Production\Kitchen\DTO;

final readonly class CancelKitchenDto
{
    public function __construct(
        public int $orderId,
    ) {}
}
