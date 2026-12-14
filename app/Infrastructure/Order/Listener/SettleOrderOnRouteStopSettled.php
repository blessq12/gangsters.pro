<?php

namespace App\Infrastructure\Order\Listener;

use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Repository\OrderRepository;

/**
 * Проекция финального статуса/оплаты по исходу Delivery (не коммерция Order).
 * Delivery закрыл остановку; Order применяет оплату (если есть) и финальный статус.
 * ActivityLog пишет Observer на RouteStopSettled / OrderStatusChanged.
 */
final class SettleOrderOnRouteStopSettled
{
    public function __construct(
        private readonly OrderRepository $orders,
    ) {}

    public function handle(RouteStopSettled $event): void
    {
        $order = $this->orders->findById($event->orderId);
        if ($order === null) {
            return;
        }

        if ($event->outcome === RouteStopSettled::OUTCOME_DELIVERED && $event->paymentMethod !== null) {
            $this->applyPaymentTerms($order, $event);
        }

        match ($event->outcome) {
            RouteStopSettled::OUTCOME_DELIVERED => $order->markDelivered(),
            RouteStopSettled::OUTCOME_WRITTEN_OFF => $order->writeOff($event->reason),
            default => throw new \InvalidArgumentException('Неизвестный исход остановки: '.$event->outcome),
        };

        $this->orders->save($order);
    }

    private function applyPaymentTerms(Order $order, RouteStopSettled $event): void
    {
        $method = (string) $event->paymentMethod;
        $changeFrom = $method === 'cash' ? $order->changeFromRubles() : null;
        $order->replacePaymentTerms($method, $changeFrom);
    }
}
