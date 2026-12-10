<?php

namespace App\Application\Order\Command;

use App\Application\Order\DTO\ReleaseToKitchenDto;
use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Shared\Transaction\TransactionManager;

/**
 * Выпуск предзаказа на кухню: confirmed_preorder → confirmed + OrderConfirmed.
 */
final class ReleaseToKitchenUseCase
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly AdminOrderPresenter $presenter,
        private readonly DomainEventPublisher $events,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(ReleaseToKitchenDto $dto): array
    {
        return $this->transaction->run(function () use ($dto): array {
            $order = $this->requireOrderForUpdate($dto->orderId);
            if ($order->status() === OrderStatus::Confirmed) {
                return $this->presenter->present($order);
            }

            $order->releaseToKitchen($dto->actorEmployeeId);
            $this->orders->save($order);
            $this->events->publish($order);

            return $this->presenter->present($this->requireOrder($order->id()));
        });
    }

    private function requireOrder(int $orderId): Order
    {
        return $this->orders->findById($orderId)
            ?? throw new \InvalidArgumentException('Заказ не найден.');
    }

    private function requireOrderForUpdate(int $orderId): Order
    {
        return $this->orders->findByIdForUpdate($orderId)
            ?? throw new \InvalidArgumentException('Заказ не найден.');
    }
}