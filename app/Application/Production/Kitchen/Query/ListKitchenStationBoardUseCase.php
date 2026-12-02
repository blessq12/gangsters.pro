<?php

namespace App\Application\Production\Kitchen\Query;

use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Domain\Core\Production\Repository\StationShiftRepository;

/**
 * Очередь категории + единицы, назначенные на станцию (чтение, без FAIR/CHUNK).
 */
final class ListKitchenStationBoardUseCase
{
    public function __construct(
        private readonly OrderKitchenViewRepository $kitchens,
        private readonly StationShiftRepository $shifts,
    ) {}

    /**
     * @return array{
     *     branch_id: int,
     *     station_id: int,
     *     category: string,
     *     assigned: list<array<string, mixed>>,
     *     queue: list<array<string, mixed>>
     * }
     */
    public function execute(int $branchId, int $stationId, ?StationCategory $category = null): array
    {
        if ($branchId < 1 || $stationId < 1) {
            throw new \InvalidArgumentException('branch_id и station_id должны быть положительными.');
        }

        $resolved = $category ?? $this->shifts->findCategory($branchId, $stationId);
        if ($resolved === null) {
            throw new \InvalidArgumentException('Станция не занята: укажите category или сделайте claim.');
        }

        $orders = $this->kitchens->listActiveByBranch($branchId);
        usort(
            $orders,
            static fn ($a, $b): int => $a->openedAt() <=> $b->openedAt(),
        );

        $assigned = [];
        $queue = [];

        foreach ($orders as $order) {
            foreach ($order->units() as $unit) {
                if (! $unit->isActive()) {
                    continue;
                }

                $row = [
                    'order_id' => $order->orderId(),
                    'opened_at' => $order->openedAt()->format(DATE_ATOM),
                    'unit' => [
                        'id' => $unit->id(),
                        'product_id' => $unit->productId(),
                        'name' => $unit->name(),
                        'class' => $unit->class()->value,
                        'status' => $unit->status()->value,
                        'station_id' => $unit->stationId(),
                        'batch_id' => $unit->batchId(),
                    ],
                    'cutting_gate_open' => $order->isCuttingGateOpen(),
                    'assembly_gate_open' => $order->isAssemblyGateOpen(),
                ];

                if ($resolved === StationCategory::Cutter) {
                    if ($unit->status() === WorkUnitStatus::Cutting && $unit->stationId() === $stationId) {
                        $assigned[] = $row;
                    } elseif (
                        $unit->status() === WorkUnitStatus::Cooked
                        && $order->isCuttingGateOpen()
                    ) {
                        $queue[] = $row;
                    }

                    continue;
                }

                $class = $resolved === StationCategory::Ordinary
                    ? WorkUnitClass::Ordinary
                    : WorkUnitClass::Hot;

                if ($unit->class() !== $class) {
                    continue;
                }

                if ($unit->status() === WorkUnitStatus::Assigned && $unit->stationId() === $stationId) {
                    $assigned[] = $row;
                } elseif ($unit->status() === WorkUnitStatus::Waiting) {
                    $queue[] = $row;
                }
            }
        }

        return [
            'branch_id' => $branchId,
            'station_id' => $stationId,
            'category' => $resolved->value,
            'assigned' => $assigned,
            'queue' => $queue,
        ];
    }
}
