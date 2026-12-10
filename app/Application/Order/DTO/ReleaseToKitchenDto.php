<?php

namespace App\Application\Order\DTO;

final readonly class ReleaseToKitchenDto
{
    public function __construct(
        public int $orderId,
        public ?int $actorEmployeeId = null,
    ) {}
}