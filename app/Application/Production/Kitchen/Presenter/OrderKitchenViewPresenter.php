<?php

namespace App\Application\Production\Kitchen\Presenter;

use App\Domain\Core\Production\Entity\OrderKitchenView;

final class OrderKitchenViewPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(OrderKitchenView $view): array
    {
        $units = [];
        foreach ($view->units() as $unit) {
            $units[] = [
                'id' => $unit->id(),
                'product_id' => $unit->productId(),
                'name' => $unit->name(),
                'class' => $unit->class()->value,
                'status' => $unit->status()->value,
                'station_id' => $unit->stationId(),
                'batch_id' => $unit->batchId(),
            ];
        }

        return [
            'order_id' => $view->orderId(),
            'branch_id' => $view->branchId(),
            'cancelled' => $view->isCancelled(),
            'cutting_gate_open' => $view->isCuttingGateOpen(),
            'assembly_gate_open' => $view->isAssemblyGateOpen(),
            'units' => $units,
        ];
    }
}
