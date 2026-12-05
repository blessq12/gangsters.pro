<?php

namespace Tests\Unit\Infrastructure\Client\Listener;

use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Supporting\Client\Port\ClientPushNotifierPort;
use App\Infrastructure\Client\Listener\PushClientOrderStatusOnChanged;
use PHPUnit\Framework\TestCase;

final class PushClientOrderStatusOnChangedTest extends TestCase
{
    public function test_client_status_ставит_push_в_очередь_notifier(): void
    {
        $notifier = new class implements ClientPushNotifierPort
        {
            public ?int $clientId = null;

            /** @var array<string, mixed>|null */
            public ?array $payload = null;

            public function notifyClient(int $clientId, array $payload): void
            {
                $this->clientId = $clientId;
                $this->payload = $payload;
            }
        };

        $listener = new PushClientOrderStatusOnChanged($notifier);
        $listener->handle(new OrderStatusChanged(
            orderId: 99,
            clientId: 5,
            status: 'in_transit',
            fromStatus: 'assigned_to_route',
            number: 'ORD-0099-26',
        ));

        $this->assertSame(5, $notifier->clientId);
        $this->assertNotNull($notifier->payload);
        $this->assertSame('order.status_changed', $notifier->payload['type']);
        $this->assertSame('Заказ ORD-0099-26', $notifier->payload['title']);
        $this->assertSame('В пути', $notifier->payload['message']);
        $this->assertSame(99, $notifier->payload['order_id']);
        $this->assertSame('in_transit', $notifier->payload['status']);
    }

    public function test_guest_без_client_id_skip(): void
    {
        $notifier = new class implements ClientPushNotifierPort
        {
            public bool $called = false;

            public function notifyClient(int $clientId, array $payload): void
            {
                $this->called = true;
            }
        };

        $listener = new PushClientOrderStatusOnChanged($notifier);
        $listener->handle(new OrderStatusChanged(
            orderId: 1,
            clientId: null,
            status: 'confirmed',
            fromStatus: 'new',
            number: 'ORD-0001-26',
        ));

        $this->assertFalse($notifier->called);
    }
}
