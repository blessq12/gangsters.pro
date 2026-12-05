<?php

namespace App\Infrastructure\Client\Listener;

use App\Application\Client\Support\ClientOrderStatusLabelRu;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Supporting\Client\Port\ClientPushNotifierPort;

/**
 * Domain OrderStatusChanged → Web Push клиенту (не staff DomainEventToNotificationMapper).
 */
final class PushClientOrderStatusOnChanged
{
    public function __construct(
        private readonly ClientPushNotifierPort $push,
    ) {}

    public function handle(OrderStatusChanged $event): void
    {
        $clientId = $event->clientId;
        if ($clientId === null || $clientId < 1) {
            return;
        }

        $number = trim($event->number);
        $label = ClientOrderStatusLabelRu::format($event->status);
        $title = $number !== '' ? 'Заказ '.$number : 'Заказ';

        $this->push->notifyClient($clientId, [
            'type' => 'order.status_changed',
            'title' => $title,
            'message' => $label,
            'body' => $label,
            'order_id' => $event->orderId,
            'status' => $event->status,
            'number' => $event->number,
        ]);
    }
}
