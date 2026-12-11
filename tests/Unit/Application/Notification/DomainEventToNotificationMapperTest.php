<?php

namespace Tests\Unit\Application\Notification;

use App\Application\Notification\Mapper\DomainEventToNotificationMapper;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Routing\Entity\RouteSheet;
use App\Domain\Core\Delivery\Routing\Repository\RouteSheetRepository;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use App\Domain\Supporting\Notification\NotificationMessage;
use App\Infrastructure\Notification\Realtime\RealtimeChannelMap;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DomainEventToNotificationMapperTest extends TestCase
{
    public function test_order_placed_только_administrator_ops(): void
    {
        $mapper = $this->mapper();

        $messages = $mapper->map(new OrderPlaced(
            orderId: 42,
            branchId: 7,
            status: 'new',
            occurredAt: new DateTimeImmutable('2026-01-01T12:00:00+00:00'),
            actorEmployeeId: 9,
        ));

        $this->assertCount(1, $messages);
        $this->assertSame('administrator', $messages[0]->audience);
        $this->assertSame('orders', $messages[0]->context);
        $this->assertSame('order.placed', $messages[0]->type);
        $this->assertFalse($messages[0]->silent);
        $this->assertSame(9, $messages[0]->actorEmployeeId);
        $this->assertSame(['private-branch.7.ops'], $this->channelNames($messages[0]));
    }

    public function test_order_confirmed_только_kitchen_без_orders_копии(): void
    {
        $mapper = $this->mapper();

        $messages = $mapper->map(new OrderConfirmed(
            orderId: 10,
            branchId: 3,
            amountKopecks: 1000,
            paymentMethod: 'cash',
            changeFromRubles: null,
            productionLines: [],
            packingComplements: [],
            actorEmployeeId: 55,
        ));

        $this->assertCount(1, $messages);
        $this->assertSame('kitchen', $messages[0]->audience);
        $this->assertSame('kitchen', $messages[0]->context);
        $this->assertSame(55, $messages[0]->actorEmployeeId);
        $this->assertSame(['private-branch.3.kitchen'], $this->channelNames($messages[0]));
    }

    public function test_order_status_changed_silent_на_administrator_ops(): void
    {
        $order = Order::restore(
            id: 44,
            source: 'site',
            checkoutId: 'chk-44',
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Confirmed,
            lines: [new OrderLine(1, 'Ролл', 10000, 1, OrderLineType::Regular)],
            client: new OrderClientSnapshot(1, 'Клиент', '+79001112233'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-01-01T10:00:00+00:00'),
            branchId: 7,
            paymentMethod: 'cash',
            scheduledAt: new DateTimeImmutable('2026-01-02T18:00:00+00:00'),
        );

        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findById')->with(44)->willReturn($order);

        $mapper = new DomainEventToNotificationMapper(
            $orders,
            $this->createMock(KitchenTicketRepository::class),
            $this->createMock(RouteSheetRepository::class),
        );

        $messages = $mapper->map(new OrderStatusChanged(
            orderId: 44,
            clientId: 1,
            status: 'confirmed',
            fromStatus: 'confirmed_preorder',
            number: 'ORD-44',
            occurredAt: new DateTimeImmutable('2026-01-01T12:00:00+00:00'),
        ));

        $this->assertCount(1, $messages);
        $this->assertSame('administrator', $messages[0]->audience);
        $this->assertSame('orders', $messages[0]->context);
        $this->assertSame('order.status_changed', $messages[0]->type);
        $this->assertTrue($messages[0]->silent);
        $this->assertSame(44, $messages[0]->orderId);
        $this->assertSame(['private-branch.7.ops'], $this->channelNames($messages[0]));
    }

    public function test_ticket_started_и_completed_на_administrator(): void
    {
        $ticket = $this->ticket(branchId: 4, orderId: 11);
        $tickets = $this->createMock(KitchenTicketRepository::class);
        $tickets->method('findByOrderId')->with(11)->willReturn($ticket);

        $mapper = new DomainEventToNotificationMapper(
            $this->createMock(OrderRepository::class),
            $tickets,
            $this->createMock(RouteSheetRepository::class),
        );

        $started = $mapper->map(new KitchenTicketStarted(
            orderId: 11,
            ticketId: 99,
            startedAt: new DateTimeImmutable('2026-01-01T12:00:00+00:00'),
            employeeId: 21,
        ));
        $this->assertCount(1, $started);
        $this->assertSame('administrator', $started[0]->audience);
        $this->assertSame(21, $started[0]->actorEmployeeId);
        $this->assertSame(['private-branch.4.ops'], $this->channelNames($started[0]));

        $completed = $mapper->map(new KitchenTicketCompleted(
            orderId: 11,
            ticketId: 99,
            completedAt: new DateTimeImmutable('2026-01-01T12:05:00+00:00'),
            employeeId: 21,
        ));
        $this->assertCount(1, $completed);
        $this->assertSame('administrator', $completed[0]->audience);
        $this->assertSame('orders', $completed[0]->context);
        $this->assertFalse($completed[0]->silent);
        $this->assertSame(['private-branch.4.ops'], $this->channelNames($completed[0]));
    }

    public function test_line_packed_silent_на_administrator(): void
    {
        $ticket = $this->ticket(branchId: 2, orderId: 5);
        $tickets = $this->createMock(KitchenTicketRepository::class);
        $tickets->method('findByOrderId')->with(5)->willReturn($ticket);

        $mapper = new DomainEventToNotificationMapper(
            $this->createMock(OrderRepository::class),
            $tickets,
            $this->createMock(RouteSheetRepository::class),
        );

        $messages = $mapper->map(new KitchenTicketLinePacked(
            orderId: 5,
            ticketId: 8,
            lineId: 1,
            employeeId: 9,
            packedAt: new DateTimeImmutable('2026-01-01T12:00:00+00:00'),
            allLinesPacked: true,
        ));

        $this->assertCount(1, $messages);
        $this->assertTrue($messages[0]->silent);
        $this->assertSame('administrator', $messages[0]->audience);
        $this->assertSame(['private-branch.2.ops'], $this->channelNames($messages[0]));
    }

    public function test_route_sheet_taken_recipient_courier_actor_admin(): void
    {
        $sheet = RouteSheet::release(6, [1, 2]);
        $sheet->assignId(100);
        $sheet->pullDomainEvents();

        $sheets = $this->createMock(RouteSheetRepository::class);
        $sheets->method('findById')->with(100)->willReturn($sheet);

        $mapper = new DomainEventToNotificationMapper(
            $this->createMock(OrderRepository::class),
            $this->createMock(KitchenTicketRepository::class),
            $sheets,
        );

        $messages = $mapper->map(new RouteSheetTaken(
            routeSheetId: 100,
            orderIds: [1, 2],
            courierId: 77,
            actorEmployeeId: 12,
        ));

        $this->assertCount(1, $messages);
        $msg = $messages[0];
        $this->assertSame('courier', $msg->audience);
        $this->assertSame('delivery', $msg->context);
        $this->assertSame(12, $msg->actorEmployeeId);
        $this->assertSame(77, $msg->recipientEmployeeId);
        $this->assertFalse($msg->silent);
        $this->assertSame(['private-branch.6.delivery'], $this->channelNames($msg));
    }

    public function test_order_note_added_на_notes_канал_с_превью_и_actor(): void
    {
        $mapper = $this->mapper();
        $body = str_repeat('а', 130);

        $messages = $mapper->map(new OrderNoteAdded(
            orderId: 88,
            branchId: 5,
            note: [
                'id' => 17,
                'body' => $body,
                'author_employee_id' => 9,
                'author_name' => 'Анна',
                'author_role' => 'administrator',
                'created_at' => '2026-01-01T12:00:00+00:00',
            ],
            actorEmployeeId: 9,
            occurredAt: new DateTimeImmutable('2026-01-01T12:00:00+00:00'),
        ));

        $this->assertCount(1, $messages);
        $msg = $messages[0];
        $this->assertSame('notes', $msg->audience);
        $this->assertSame('orders', $msg->context);
        $this->assertSame('order.note_added', $msg->type);
        $this->assertFalse($msg->silent);
        $this->assertSame(9, $msg->actorEmployeeId);
        $this->assertSame(88, $msg->orderId);
        $this->assertSame(17, $msg->data['note']['id'] ?? null);
        $this->assertStringContainsString('#88', $msg->message);
        $this->assertLessThanOrEqual(120, mb_strlen(explode(' · ', $msg->message)[0]));
        $this->assertSame(['private-branch.5.notes'], $this->channelNames($msg));
    }

    private function mapper(): DomainEventToNotificationMapper
    {
        return new DomainEventToNotificationMapper(
            $this->createMock(OrderRepository::class),
            $this->createMock(KitchenTicketRepository::class),
            $this->createMock(RouteSheetRepository::class),
        );
    }

    private function ticket(int $branchId, int $orderId): KitchenTicket
    {
        $line = KitchenTicketLine::snapshot(1, 'Ролл', 1, false);
        $line->assignId(1);
        $ticket = KitchenTicket::queue($orderId, $branchId, [$line]);
        $ticket->assignId(1);

        return $ticket;
    }

    /**
     * @return list<string>
     */
    private function channelNames(NotificationMessage $message): array
    {
        return RealtimeChannelMap::channelNames($message);
    }
}
