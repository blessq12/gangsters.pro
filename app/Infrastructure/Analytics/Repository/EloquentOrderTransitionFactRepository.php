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

    public function findReleasedAtByOrderIds(array $orderIds): array
    {
        $ids = [];
        foreach ($orderIds as $orderId) {
            $id = (int) $orderId;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        $rows = OrderTransitionFactModel::query()
            ->whereIn('order_id', $ids)
            ->where('to_status', 'confirmed')
            ->orderBy('occurred_at')
            ->get(['order_id', 'occurred_at']);

        $map = [];
        foreach ($rows as $row) {
            $orderId = (int) $row->order_id;
            if (isset($map[$orderId])) {
                continue;
            }
            $map[$orderId] = new DateTimeImmutable((string) $row->occurred_at);
        }

        return $map;
    }

    private function normalizeTimestamp(DateTimeImmutable $occurredAt): string
    {
        return $occurredAt->format('Y-m-d H:i:s');
    }
}
