<?php

namespace App\Infrastructure\Production\Repository;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Infrastructure\Production\Mapper\OrderKitchenViewMapper;
use App\Infrastructure\Production\Model\KitchenUnitModel;
use App\Infrastructure\Production\Model\OrderKitchenModel;
use Illuminate\Support\Facades\DB;

final class EloquentOrderKitchenViewRepository implements OrderKitchenViewRepository
{
    public function __construct(
        private readonly OrderKitchenViewMapper $mapper,
    ) {}

    public function findByOrderId(int $orderId): ?OrderKitchenView
    {
        $row = OrderKitchenModel::query()
            ->with('units')
            ->where('order_id', $orderId)
            ->first();

        return $row instanceof OrderKitchenModel ? $this->mapper->toDomain($row) : null;
    }

    public function listActiveByBranch(int $branchId): array
    {
        return OrderKitchenModel::query()
            ->with('units')
            ->where('branch_id', $branchId)
            ->where('cancelled', false)
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get()
            ->map(fn (OrderKitchenModel $row): OrderKitchenView => $this->mapper->toDomain($row))
            ->all();
    }

    public function save(OrderKitchenView $view): void
    {
        DB::transaction(function () use ($view): void {
            $payload = $this->mapper->toPersistence($view);

            $row = OrderKitchenModel::query()->updateOrCreate(
                ['order_id' => $view->orderId()],
                $payload['order'],
            );

            KitchenUnitModel::query()
                ->where('kitchen_order_id', $row->id)
                ->delete();

            foreach ($payload['units'] as $unit) {
                KitchenUnitModel::query()->create([
                    ...$unit,
                    'kitchen_order_id' => $row->id,
                ]);
            }
        });
    }
}
