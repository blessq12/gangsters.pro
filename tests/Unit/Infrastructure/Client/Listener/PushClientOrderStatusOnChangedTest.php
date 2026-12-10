<?php

namespace Tests\Unit\Infrastructure\Client\Listener;

use App\Application\Client\Event\ClientPushDeliveryRequested;
use App\Application\Shared\IntegrationEventPublisher;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Supporting\Client\Port\ClientPushNotifierPort;
use App\Infrastructure\Client\Listener\DeliverClientPushOnRequested;
use App\Infrastructure\Client\Listener\PushClientOrderStatusOnChanged;
use App\Shared\Queue\QueueName;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class PushClientOrderStatusOnChangedTest extends TestCase
{
    public function test_client_status_публикует_push_event_без_sync_notifier(): void
    {
        $published = [];
        $integration = new class($published) implements IntegrationEventPublisher
        {
            /**
             * @param  list<object>  $published
             */
            public function __construct(private array &$published) {}

            public function publish(object $event): void
            {
                $this->published[] = $event;
            }
        };

        $listener = new PushClientOrderStatusOnChanged($integration);
        $listener->handle(new OrderStatusChanged(
            orderId: 99,
            clientId: 5,
            status: 'in_transit',
            fromStatus: 'assigned_to_route',
            number: 'ORD-0099-26',
            occurredAt: new DateTimeImmutable('2026-02-01T10:00:00+00:00'),
        ));

        $this->assertCount(1, $published);
        $this->assertInstanceOf(ClientPushDeliveryRequested::class, $published[0]);
        $this->assertSame(5, $published[0]->clientId);
        $this->assertSame('order.status_changed', $published[0]->payload['type']);
        $this->assertSame('Заказ ORD-0099-26', $published[0]->payload['title']);
        $this->assertSame('В пути', $published[0]->payload['message']);
        $this->assertSame(99, $published[0]->payload['order_id']);
        $this->assertSame('in_transit', $published[0]->payload['status']);
    }

    public function test_guest_без_client_id_skip(): void
    {
        $published = [];
        $integration = new class($published) implements IntegrationEventPublisher
        {
            /**
             * @param  list<object>  $published
             */
            public function __construct(private array &$published) {}

            public function publish(object $event): void
            {
                $this->published[] = $event;
            }
        };

        $listener = new PushClientOrderStatusOnChanged($integration);
        $listener->handle(new OrderStatusChanged(
            orderId: 1,
            clientId: null,
            status: 'confirmed',
            fromStatus: 'new',
            number: 'ORD-0001-26',
            occurredAt: new DateTimeImmutable('2026-02-01T10:00:00+00:00'),
        ));

        $this->assertSame([], $published);
    }

    public function test_delivery_listener_канон_очереди_push_after_commit(): void
    {
        $this->assertTrue(is_a(DeliverClientPushOnRequested::class, ShouldQueueAfterCommit::class, true));
        $listener = new DeliverClientPushOnRequested(
            new class implements ClientPushNotifierPort
            {
                public function notifyClient(int $clientId, array $payload): void {}
            },
        );
        $this->assertSame(QueueName::Push->value, $listener->viaQueue());
        $this->assertSame('push', $listener->queue);
    }

    public function test_client_push_delivery_listener_уходит_в_очередь_push(): void
    {
        Queue::fake();

        Event::dispatch(new ClientPushDeliveryRequested(
            clientId: 5,
            payload: [
                'type' => 'order.status_changed',
                'title' => 'Заказ',
                'message' => 'В пути',
                'order_id' => 99,
            ],
        ));

        Queue::assertPushedOn('push', CallQueuedListener::class, function (CallQueuedListener $job): bool {
            return $job->class === DeliverClientPushOnRequested::class;
        });
    }
}
