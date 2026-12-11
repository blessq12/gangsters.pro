<?php

namespace App\Infrastructure\Order\Repository;

use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Order\ValueObject\OrderNumber;
use App\Infrastructure\Order\Mapper\OrderMapper;
use App\Infrastructure\Order\Model\OrderLineModel;
use App\Infrastructure\Order\Model\OrderModel;
use App\Shared\Sla\OrderFulfillmentMinutes;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class EloquentOrderRepository implements OrderRepository
{
    public function __construct(
        private readonly OrderMapper $mapper,
        private readonly DomainEventPublisher $events,
    ) {}

    public function findById(int $id): ?Order
    {
        $row = OrderModel::query()->with('lines')->find($id);

        return $row instanceof OrderModel ? $this->mapper->toDomain($row) : null;
    }

    public function findByIdForUpdate(int $id): ?Order
    {
        $row = OrderModel::query()->with('lines')->lockForUpdate()->find($id);

        return $row instanceof OrderModel ? $this->mapper->toDomain($row) : null;
    }

    public function findByClientRequestId(string $clientRequestId): ?Order
    {
        $row = OrderModel::query()
            ->with('lines')
            ->where('checkout_id', $clientRequestId)
            ->first();

        return $row instanceof OrderModel ? $this->mapper->toDomain($row) : null;
    }

    public function count(array $filters = []): int
    {
        return $this->filteredQuery($filters)->count();
    }

    public function countByStatusFiltered(
        ?int $branchId = null,
        ?DateTimeImmutable $createdFrom = null,
        ?DateTimeImmutable $createdTo = null,
    ): array {
        $query = OrderModel::query();
        if ($branchId !== null && $branchId > 0) {
            $query->where('branch_id', $branchId);
        }
        if ($createdFrom !== null) {
            $query->where('created_at', '>=', $createdFrom->format('Y-m-d H:i:s'));
        }
        if ($createdTo !== null) {
            $query->where('created_at', '<=', $createdTo->format('Y-m-d H:i:s'));
        }

        $counts = [];
        $rows = $query
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->get();

        foreach ($rows as $row) {
            $counts[(string) $row->status] = (int) $row->aggregate;
        }

        return $counts;
    }

    public function countOpsSnapshot(?int $branchId = null): array
    {
        $base = OrderModel::query();
        if ($branchId !== null && $branchId > 0) {
            $base->where('branch_id', $branchId);
        }

        $byStatus = [];
        $rows = (clone $base)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->get();
        foreach ($rows as $row) {
            $byStatus[(string) $row->status] = (int) $row->aggregate;
        }

        $readyCourier = (int) (clone $base)
            ->where('status', 'ready')
            ->where('delivery_type', 'courier')
            ->count();

        return [
            'new' => (int) ($byStatus['new'] ?? 0),
            'preparing' => (int) ($byStatus['preparing'] ?? 0),
            'ready' => (int) ($byStatus['ready'] ?? 0),
            'ready_courier' => $readyCourier,
            'in_transit' => (int) ($byStatus['in_transit'] ?? 0),
        ];
    }

    public function countByStatusMatching(array $filters = []): array
    {
        $scope = $filters;
        unset($scope['status']);

        $counts = [];
        $rows = $this->filteredQuery($scope)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->get();

        foreach ($rows as $row) {
            $counts[(string) $row->status] = (int) $row->aggregate;
        }

        return $counts;
    }

    public function listPage(int $offset, int $limit, array $filters = []): array
    {
        /** @var Collection<int, OrderModel> $rows */
        $rows = $this->filteredQuery($filters)
            ->with('lines')
            ->orderByDesc('id')
            ->offset(max(0, $offset))
            ->limit(max(1, $limit))
            ->get();

        return $rows
            ->map(fn (OrderModel $row): Order => $this->mapper->toDomain($row))
            ->all();
    }

    public function listConfirmedPreordersDueForRelease(DateTimeImmutable $now): array
    {
        $minutes = OrderFulfillmentMinutes::resolve();
        $threshold = $now->modify('+'.$minutes.' minutes');

        /** @var Collection<int, OrderModel> $rows */
        $rows = OrderModel::query()
            ->with('lines')
            ->where('status', OrderStatus::ConfirmedPreorder->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', $threshold->format('Y-m-d H:i:s'))
            ->orderBy('id')
            ->get();

        return $rows
            ->map(fn (OrderModel $row): Order => $this->mapper->toDomain($row))
            ->all();
    }

    public function listByClientId(int $clientId): array
    {
        /** @var Collection<int, OrderModel> $rows */
        $rows = OrderModel::query()
            ->with('lines')
            ->where('client_id', $clientId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return $rows
            ->map(fn (OrderModel $row): Order => $this->mapper->toDomain($row))
            ->all();
    }

    public function save(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $payload = $this->mapper->toPersistence($order);
            $orderPayload = $payload['order'];
            $lines = $payload['lines'];

            if (! $order->hasId()) {
                unset($orderPayload['id']);
                $row = OrderModel::query()->create($orderPayload);
                $order->assignId((int) $row->id);
            } else {
                $id = (int) $orderPayload['id'];
                unset($orderPayload['id']);
                OrderModel::query()->whereKey($id)->update($orderPayload);
                OrderLineModel::query()->where('order_id', $id)->delete();
            }

            foreach ($lines as $line) {
                OrderLineModel::query()->create([
                    ...$line,
                    'order_id' => $order->id(),
                ]);
            }
        });

        // Чтобы OrderStatusChanged с проекций (kitchen/delivery listeners) доходил до bus.
        $this->events->publish($order);
    }

    /**
     * @param  array{
     *     status?: string|null,
     *     q?: string|null,
     *     branch_id?: int|null,
     *     delivery_method?: string|null,
     *     created_from?: DateTimeImmutable|null,
     *     created_to?: DateTimeImmutable|null,
     *     open_only?: bool|null
     * }  $filters
     * @return Builder<OrderModel>
     */
    private function filteredQuery(array $filters): Builder
    {
        /** @var Builder<OrderModel> $query */
        $query = OrderModel::query();

        $openOnly = ! empty($filters['open_only']);

        $status = isset($filters['status']) ? trim((string) $filters['status']) : '';
        if ($status !== '') {
            $query->where('status', $status);
        } elseif ($openOnly) {
            $query->whereNotIn('status', OrderStatus::terminalValues());
        }

        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : 0;
        if ($branchId > 0) {
            $query->where('branch_id', $branchId);
        }

        $method = isset($filters['delivery_method']) ? trim((string) $filters['delivery_method']) : '';
        if ($method !== '') {
            $query->where('delivery_type', $method);
        }

        $q = isset($filters['q']) ? trim((string) $filters['q']) : '';
        $numberSearch = $this->isOrderNumberSearch($q);
        if ($q !== '') {
            $parsedNumber = OrderNumber::tryParse($q);
            $query->where(function (Builder $inner) use ($q, $parsedNumber): void {
                if ($parsedNumber !== null) {
                    $inner->orWhere('id', $parsedNumber['id']);

                    return;
                }
                if (ctype_digit($q)) {
                    $inner->orWhere('id', (int) $q);

                    return;
                }
                $like = '%'.$q.'%';
                $inner->orWhere('client_name', 'like', $like)
                    ->orWhere('client_phone', 'like', $like);
            });
        }

        // Ops queue (open_only): без day window. Number-search — тоже без интервала.
        // Operational day: COALESCE(scheduled_at, created_at).
        if (! $openOnly && ! $numberSearch) {
            $from = $filters['created_from'] ?? null;
            $to = $filters['created_to'] ?? null;
            if ($from instanceof DateTimeImmutable) {
                $query->whereRaw(
                    'COALESCE(scheduled_at, created_at) >= ?',
                    [$from->format('Y-m-d H:i:s')],
                );
            }
            if ($to instanceof DateTimeImmutable) {
                $query->whereRaw(
                    'COALESCE(scheduled_at, created_at) <= ?',
                    [$to->format('Y-m-d H:i:s')],
                );
            }
        }

        return $query;
    }

    private function isOrderNumberSearch(string $q): bool
    {
        if ($q === '') {
            return false;
        }
        if (OrderNumber::tryParse($q) !== null) {
            return true;
        }

        return ctype_digit($q);
    }
}
