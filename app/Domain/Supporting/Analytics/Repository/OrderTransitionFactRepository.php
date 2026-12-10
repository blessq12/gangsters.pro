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

    /**
     * @param  list<int>  $orderIds
     * @return array<int, DateTimeImmutable> map orderId → occurred_at of transition to `confirmed`
     */
    public function findReleasedAtByOrderIds(array $orderIds): array;
}
