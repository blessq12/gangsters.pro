<?php

namespace App\Domain\Core\Production\Repository;

use App\Domain\Core\Production\Entity\OrderKitchenView;

interface OrderKitchenViewRepository
{
    public function findByOrderId(int $orderId): ?OrderKitchenView;

    /**
     * Активные (не cancelled) кухни филиала.
     *
     * @return list<OrderKitchenView>
     */
    public function listActiveByBranch(int $branchId): array;

    public function save(OrderKitchenView $view): void;
}
