<?php

namespace App\Domain\Supporting\Analytics\Repository;

use DateTimeImmutable;

interface OrderTransitionFactRepository
{
    public function record(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $occurredAt,
        ?int $actorEmployeeId = null,
        ?string $source = null,
    ): void;
}
