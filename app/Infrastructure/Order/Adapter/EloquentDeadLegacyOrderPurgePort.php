<?php

namespace App\Infrastructure\Order\Adapter;

use App\Application\Order\Port\DeadLegacyOrderPurgePort;
use App\Application\Shared\ActivityLog\ActivityEntry;
use App\Application\Shared\ActivityLog\ActivityLogRepository;
use App\Domain\Core\Order\Specification\DeadLegacyOrderSpecification;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentDeadLegacyOrderPurgePort implements DeadLegacyOrderPurgePort
{
    public function __construct(
        private readonly ActivityLogRepository $activityLog,
    ) {}

    public function listCandidates(
        DateTimeImmutable $before,
        ?array $statusWhitelist,
        ?int $branchId,
        ?int $limit,
    ): array {
        $waiting = DeadLegacyOrderSpecification::orderOnlyWaitingValues();
        $beforeSql = $before->format('Y-m-d H:i:s');

        $query = DB::table('ORD_orders as o')
            ->select([
                'o.id as order_id',
                'o.status',
                'o.created_at',
                'o.branch_id',
            ])
            ->where('o.created_at', '<', $beforeSql)
            ->whereNotIn('o.status', $waiting)
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('PRD_tickets as t')
                    ->whereColumn('t.order_id', 'o.id');
            })
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('DLV_route_stops as s')
                    ->whereColumn('s.order_id', 'o.id');
            })
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('PAY_payments as p')
                    ->whereColumn('p.order_id', 'o.id');
            })
            ->orderBy('o.id');

        if ($statusWhitelist !== null && $statusWhitelist !== []) {
            $safe = array_values(array_filter(
                $statusWhitelist,
                static fn (string $status): bool => ! DeadLegacyOrderSpecification::isOrderOnlyWaiting($status),
            ));
            if ($safe === []) {
                return [];
            }
            $query->whereIn('o.status', $safe);
        }

        if ($branchId !== null) {
            $query->where('o.branch_id', $branchId);
        }

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        $rows = $query->get();
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'order_id' => (int) $row->order_id,
                'status' => (string) $row->status,
                'created_at' => new DateTimeImmutable((string) $row->created_at),
                'branch_id' => $row->branch_id !== null ? (int) $row->branch_id : null,
                'has_ticket' => false,
                'has_route_stop' => false,
                'has_payment' => false,
            ];
        }

        return $out;
    }

    public function stillMatches(
        int $orderId,
        DateTimeImmutable $before,
        ?array $statusWhitelist,
        ?int $branchId,
    ): bool {
        $waiting = DeadLegacyOrderSpecification::orderOnlyWaitingValues();
        $beforeSql = $before->format('Y-m-d H:i:s');

        $query = DB::table('ORD_orders as o')
            ->where('o.id', $orderId)
            ->where('o.created_at', '<', $beforeSql)
            ->whereNotIn('o.status', $waiting)
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('PRD_tickets as t')
                    ->whereColumn('t.order_id', 'o.id');
            })
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('DLV_route_stops as s')
                    ->whereColumn('s.order_id', 'o.id');
            })
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('PAY_payments as p')
                    ->whereColumn('p.order_id', 'o.id');
            });

        if ($statusWhitelist !== null && $statusWhitelist !== []) {
            $safe = array_values(array_filter(
                $statusWhitelist,
                static fn (string $status): bool => ! DeadLegacyOrderSpecification::isOrderOnlyWaiting($status),
            ));
            if ($safe === []) {
                return false;
            }
            $query->whereIn('o.status', $safe);
        }

        if ($branchId !== null) {
            $query->where('o.branch_id', $branchId);
        }

        return $query->exists();
    }

    public function deleteOrder(int $orderId): void
    {
        $this->activityLog->deleteBySubject(ActivityEntry::SUBJECT_ORDER, $orderId);
        DB::table('ORD_orders')->where('id', $orderId)->delete();
    }
}
