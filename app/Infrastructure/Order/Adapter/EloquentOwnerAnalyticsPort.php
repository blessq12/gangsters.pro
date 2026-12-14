<?php

namespace App\Infrastructure\Order\Adapter;

use App\Application\Order\Port\OwnerAnalyticsPort;
use App\Infrastructure\Order\Model\OrderModel;
use DateTimeImmutable;

final class EloquentOwnerAnalyticsPort implements OwnerAnalyticsPort
{
    public function listOrderFacts(
        DateTimeImmutable $createdFrom,
        DateTimeImmutable $createdTo,
        ?int $branchId = null,
    ): array {
        $query = OrderModel::query()
            ->where('created_at', '>=', $createdFrom->format('Y-m-d H:i:s'))
            ->where('created_at', '<=', $createdTo->format('Y-m-d H:i:s'));

        if ($branchId !== null && $branchId > 0) {
            $query->where('branch_id', $branchId);
        }

        $rows = $query
            ->orderBy('id')
            ->get([
                'status',
                'delivery_type',
                'scheduled_at',
                'total_kopecks',
                'delivery_fee_kopecks',
                'created_at',
                'released_at',
                'phase_marks',
            ]);

        $facts = [];
        foreach ($rows as $row) {
            $createdAt = $row->created_at;
            if ($createdAt === null) {
                continue;
            }

            $facts[] = [
                'status' => (string) $row->status,
                'delivery_type' => (string) $row->delivery_type,
                'scheduled_at' => $row->scheduled_at !== null
                    ? DateTimeImmutable::createFromInterface($row->scheduled_at)
                    : null,
                'total_kopecks' => (int) $row->total_kopecks,
                'delivery_fee_kopecks' => (int) $row->delivery_fee_kopecks,
                'created_at' => DateTimeImmutable::createFromInterface($createdAt),
                'released_at' => $row->released_at !== null
                    ? DateTimeImmutable::createFromInterface($row->released_at)
                    : null,
                'phase_marks' => is_array($row->phase_marks) ? $row->phase_marks : null,
            ];
        }

        return $facts;
    }
}
