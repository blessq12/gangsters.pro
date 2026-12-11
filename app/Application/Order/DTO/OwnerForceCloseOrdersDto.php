<?php

namespace App\Application\Order\DTO;

final readonly class OwnerForceCloseOrdersDto
{
    /**
     * @param  list<int>  $orderIds
     */
    public function __construct(
        public array $orderIds,
        public string $outcome,
        public string $reason,
        public ?int $actorEmployeeId,
    ) {}
}
