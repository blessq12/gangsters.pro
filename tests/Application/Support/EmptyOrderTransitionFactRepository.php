<?php

namespace Tests\Application\Support;

use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use DateTimeImmutable;

final class EmptyOrderTransitionFactRepository implements OrderTransitionFactRepository
{
    public function record(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $occurredAt,
        ?int $actorEmployeeId = null,
        ?string $source = null,
    ): void {}

    public function findReleasedAtByOrderIds(array $orderIds): array
    {
        return [];
    }

    public function listReleasesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return [];
    }

    public function findFirstToStatusByOrderIds(array $orderIds, string $toStatus): array
    {
        return [];
    }
}