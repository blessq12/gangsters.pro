<?php

namespace App\Infrastructure\Analytics\Repository;

use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use App\Infrastructure\Analytics\Model\OrderTransitionFactModel;
use DateTimeImmutable;

final class EloquentOrderTransitionFactRepository implements OrderTransitionFactRepository
{
    public function record(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $occurredAt,
        ?int $actorEmployeeId = null,
        ?string $source = null,
    ): void {
        OrderTransitionFactModel::query()->insertOrIgnore([
            'order_id' => $orderId,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'occurred_at' => $this->normalizeTimestamp($occurredAt),
            'actor_employee_id' => $actorEmployeeId !== null && $actorEmployeeId > 0
                ? $actorEmployeeId
                : null,
            'source' => $source !== null && $source !== '' ? $source : null,
        ]);
    }

    private function normalizeTimestamp(DateTimeImmutable $occurredAt): string
    {
        return $occurredAt->format('Y-m-d H:i:s');
    }
}
