<?php

namespace App\Application\Client\Query;

use App\Application\Client\Presenter\ClientOrderHistoryPresenter;
use App\Domain\Core\Order\Repository\OrderRepository;

/**
 * История заказов ЛК: OrderRepository → ACL presenter.
 * Один список, свежие первыми (как listByClientId).
 */
final class GetClientOrderHistoryUseCase
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ClientOrderHistoryPresenter $presenter,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function execute(int $clientId): array
    {
        if ($clientId < 1) {
            return [];
        }

        return $this->presenter->presentMany(
            $this->orders->listByClientId($clientId),
        );
    }
}
