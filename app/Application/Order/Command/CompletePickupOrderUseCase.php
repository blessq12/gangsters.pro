<?php

namespace App\Application\Order\Command;

use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Shared\Enum\PaymentMethod;
use App\Shared\Transaction\TransactionManager;

/**
 * Выдача самовывоза. Факт оплаты — как у courier settle; paid закрывает слушатель OrderPickedUp.
 */
final class CompletePickupOrderUseCase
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
    public function execute(int $orderId, string $paymentMethod, ?int $actorEmployeeId = null): array
    {
        return $this->transaction->run(function () use ($orderId, $paymentMethod, $actorEmployeeId): array {
            $method = $this->normalizePaymentMethod($paymentMethod);
            $order = $this->requireOrder($orderId);
            $changeFrom = $method === PaymentMethod::Cash->value ? $order->changeFromRubles() : null;
            $order->replacePaymentTerms($method, $changeFrom);
            $order->markDeliveredPickup($actorEmployeeId);
            $this->orders->save($order);
            $this->events->publish($order);

            return $this->presenter->present($this->requireOrder($order->id()));
        });
    }

    private function normalizePaymentMethod(string $paymentMethod): string
    {
        $method = trim($paymentMethod);
        if ($method === '' || ! in_array($method, PaymentMethod::placementValues(), true)) {
            throw new \InvalidArgumentException('Укажи способ оплаты при выдаче.');
        }

        return $method;
    }

    private function requireOrder(int $orderId): Order
    {
        return $this->orders->findById($orderId)
            ?? throw new \InvalidArgumentException('Заказ не найден.');
    }
}
