<?php

namespace App\Infrastructure\Production\Mapper;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Entity\WorkUnit;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Infrastructure\Production\Model\KitchenUnitModel;
use App\Infrastructure\Production\Model\OrderKitchenModel;
use DateTimeImmutable;

final class OrderKitchenViewMapper
{
    public function toDomain(OrderKitchenModel $row): OrderKitchenView
    {
        $unitRows = $row->relationLoaded('units')
            ? $row->units
            : $row->units()->get();

        $units = [];
        foreach ($unitRows as $unitRow) {
            if (! $unitRow instanceof KitchenUnitModel) {
                continue;
            }

            $stationId = $unitRow->station_id !== null ? (int) $unitRow->station_id : null;
            if ($stationId !== null && $stationId < 1) {
                $stationId = null;
            }

            $units[] = WorkUnit::restore(
                id: (string) $unitRow->unit_key,
                productId: (int) $unitRow->product_id,
                name: (string) $unitRow->name,
                class: WorkUnitClass::from((string) $unitRow->class),
                status: WorkUnitStatus::from((string) $unitRow->status),
                stationId: $stationId,
                batchId: $unitRow->batch_id !== null ? (string) $unitRow->batch_id : null,
            );
        }

        $attrs = $row->getAttributes();

        return OrderKitchenView::restore(
            orderId: (int) ($attrs['order_id'] ?? $row->order_id),
            branchId: (int) ($attrs['branch_id'] ?? $row->branch_id),
            openedAt: $this->asDateTimeImmutable($attrs['opened_at'] ?? $row->opened_at ?? null),
            units: $units,
            cuttingGateOpen: (bool) ($attrs['cutting_gate_open'] ?? $row->cutting_gate_open),
            assemblyGateOpen: (bool) ($attrs['assembly_gate_open'] ?? $row->assembly_gate_open),
            cancelled: (bool) ($attrs['cancelled'] ?? $row->cancelled),
            nextUnitSeq: max(1, (int) ($attrs['next_unit_seq'] ?? $row->next_unit_seq)),
        );
    }

    private function asDateTimeImmutable(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (is_string($value) && $value !== '') {
            return new DateTimeImmutable($value);
        }

        return new DateTimeImmutable;
    }

    /**
     * @return array{
     *   order: array<string, mixed>,
     *   units: list<array<string, mixed>>
     * }
     */
    public function toPersistence(OrderKitchenView $view): array
    {
        $units = [];
        foreach (array_values($view->units()) as $index => $unit) {
            $units[] = [
                'unit_key' => $unit->id(),
                'product_id' => $unit->productId(),
                'name' => $unit->name(),
                'class' => $unit->class()->value,
                'status' => $unit->status()->value,
                'station_id' => $unit->stationId(),
                'batch_id' => $unit->batchId(),
                'position' => $index,
            ];
        }

        return [
            'order' => [
                'order_id' => $view->orderId(),
                'branch_id' => $view->branchId(),
                'opened_at' => $view->openedAt()->format('Y-m-d H:i:s'),
                'cutting_gate_open' => $view->isCuttingGateOpen(),
                'assembly_gate_open' => $view->isAssemblyGateOpen(),
                'cancelled' => $view->isCancelled(),
                'next_unit_seq' => $view->nextUnitSeq(),
            ],
            'units' => $units,
        ];
    }
}
