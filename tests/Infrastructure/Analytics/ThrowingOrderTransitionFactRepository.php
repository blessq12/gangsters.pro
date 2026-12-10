<?php

namespace Tests\Infrastructure\Analytics;

use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * @internal
 */
final class ThrowingOrderTransitionFactRepository implements OrderTransitionFactRepository
{
    public function record(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $occurredAt,
        ?int $actorEmployeeId = null,
        ?string $source = null,
    ): void {
        throw new RuntimeException('analytics storage down');
    }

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