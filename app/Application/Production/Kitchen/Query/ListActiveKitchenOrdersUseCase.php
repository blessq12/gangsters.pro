<?php

namespace App\Application\Production\Kitchen\Query;

use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;

/** Снимок активных кухонь филиала + гейты. */
final class ListActiveKitchenOrdersUseCase
{
    public function __construct(
        private readonly OrderKitchenViewRepository $kitchens,
        private readonly OrderKitchenViewPresenter $presenter,
    ) {}

    /**
     * @return array{branch_id: int, items: list<array<string, mixed>>}
     */
    public function execute(int $branchId): array
    {
        if ($branchId < 1) {
            throw new \InvalidArgumentException('branch_id должен быть положительным.');
        }

        $orders = $this->kitchens->listActiveByBranch($branchId);
        usort(
            $orders,
            static fn ($a, $b): int => $a->openedAt() <=> $b->openedAt(),
        );

        $items = [];
        foreach ($orders as $order) {
            $presented = $this->presenter->present($order);
            $presented['opened_at'] = $order->openedAt()->format(DATE_ATOM);
            $items[] = $presented;
        }

        return [
            'branch_id' => $branchId,
            'items' => $items,
        ];
    }
}
