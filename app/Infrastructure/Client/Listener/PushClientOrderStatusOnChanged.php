<?php

namespace App\Infrastructure\Client\Listener;

use App\Application\Client\Event\ClientPushDeliveryRequested;
use App\Application\Client\Support\ClientOrderStatusLabelRu;
use App\Application\Shared\IntegrationEventPublisher;
use App\Domain\Core\Order\Event\OrderStatusChanged;

/**
 * Domain OrderStatusChanged → integration ClientPushDeliveryRequested (queue push).
 * WebPush flush не в HTTP; delivery — DeliverClientPushOnRequested.
 */
final class PushClientOrderStatusOnChanged
{
    public function __construct(
        private readonly IntegrationEventPublisher $integrationEvents,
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

        $this->integrationEvents->publish(new ClientPushDeliveryRequested(
            clientId: $clientId,
            payload: [
                'type' => 'order.status_changed',
                'title' => $title,
                'message' => $label,
                'body' => $label,
                'order_id' => $event->orderId,
                'status' => $event->status,
                'number' => $event->number,
            ],
        ));
    }
}
