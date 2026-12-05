<?php

namespace App\Infrastructure\Client\Listener;

use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Infrastructure\Client\Broadcasting\ClientOrderStatusBroadcast;

/**
 * Domain OrderStatusChanged → private client.{clientId} (не ops/Notification BC).
 */
final class BroadcastClientOrderStatusOnChanged
{
    public function handle(OrderStatusChanged $event): void
    {
        $clientId = $event->clientId;
        if ($clientId === null || $clientId < 1) {
            return;
        }

        event(new ClientOrderStatusBroadcast($clientId, [
            'order_id' => $event->orderId,
            'status' => $event->status,
            'number' => $event->number,
        ]));
    }
}
