<?php

namespace Tests\Unit\Application\Notification;

use App\Application\Notification\Event\StaffPushDeliveryRequested;
use App\Application\Notification\Listener\NotifyOnDomainEvent;
use App\Application\Notification\Mapper\DomainEventToNotificationMapper;
use App\Application\Shared\IntegrationEventPublisher;
use App\Domain\Core\Delivery\Routing\Repository\RouteSheetRepository;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;
use App\Domain\Supporting\Notification\NotificationMessage;
use App\Domain\Supporting\Notification\Port\PushNotifierPort;
use App\Domain\Supporting\Notification\Port\RealtimeNotifierPort;
use App\Infrastructure\Notification\Listener\DeliverStaffPushOnRequested;
use App\Shared\Queue\QueueName;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class NotifyOnDomainEventPushQueueTest extends TestCase
{
    public function test_notify_публикует_staff_push_event_без_sync_webpush(): void
    {
        $realtime = new class implements RealtimeNotifierPort
        {
            public int $calls = 0;

            public function notify(NotificationMessage $notification): void
            {
                $this->calls++;
            }
        };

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

        $mapper = new DomainEventToNotificationMapper(
            orders: $this->createMock(OrderRepository::class),
            tickets: $this->createMock(KitchenTicketRepository::class),
            sheets: $this->createMock(RouteSheetRepository::class),
        );

        $listener = new NotifyOnDomainEvent(
            mapper: $mapper,
            realtime: $realtime,
            integrationEvents: $integration,
        );

        $listener->handle(new OrderPlaced(
            orderId: 42,
            branchId: 7,
            status: 'new',
            occurredAt: new DateTimeImmutable('2026-12-08T12:00:00+00:00'),
            actorEmployeeId: null,
        ));

        $this->assertSame(1, $realtime->calls, 'realtime Phase 1 остаётся sync');
        $this->assertCount(1, $published);
        $this->assertInstanceOf(StaffPushDeliveryRequested::class, $published[0]);
        $this->assertSame('order.placed', $published[0]->notification->type);
    }

    public function test_delivery_listener_канон_очереди_push_after_commit(): void
    {
        $this->assertTrue(is_a(DeliverStaffPushOnRequested::class, ShouldQueueAfterCommit::class, true));
        $listener = new DeliverStaffPushOnRequested(
            new class implements PushNotifierPort
            {
                public function notify(NotificationMessage $notification): void {}
            },
        );
        $this->assertSame(QueueName::Push->value, $listener->viaQueue());
        $this->assertSame('push', $listener->queue);
    }

    public function test_staff_push_delivery_listener_уходит_в_очередь_push(): void
    {
        Queue::fake();

        Event::dispatch(new StaffPushDeliveryRequested(
            new NotificationMessage(
                id: 'n1',
                context: 'orders',
                type: 'order.placed',
                severity: 'info',
                title: 'Новый заказ',
                message: 'ORD-1',
                branchId: 3,
                audience: 'administrator',
            ),
        ));

        Queue::assertPushedOn('push', CallQueuedListener::class, function (CallQueuedListener $job): bool {
            return $job->class === DeliverStaffPushOnRequested::class;
        });
    }
}
