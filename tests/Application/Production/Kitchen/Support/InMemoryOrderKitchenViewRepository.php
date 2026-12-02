<?php

namespace Tests\Application\Production\Kitchen\Support;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;

final class InMemoryOrderKitchenViewRepository implements OrderKitchenViewRepository
{
    /** @var array<int, OrderKitchenView> */
    private array $byOrderId = [];

    public function findByOrderId(int $orderId): ?OrderKitchenView
    {
        return $this->byOrderId[$orderId] ?? null;
    }

    public function listActiveByBranch(int $branchId): array
    {
        $out = [];
        foreach ($this->byOrderId as $view) {
            if ($view->branchId() === $branchId && ! $view->isCancelled()) {
                $out[] = $view;
            }
        }

        return $out;
    }

    public function save(OrderKitchenView $view): void
    {
        $this->byOrderId[$view->orderId()] = $view;
    }
}
