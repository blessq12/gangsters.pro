<?php

namespace App\Application\Order\DTO;

final readonly class VerifyPreorderDto
{
    public function __construct(
        public int $orderId,
        public ?int $actorEmployeeId = null,
    ) {}
}