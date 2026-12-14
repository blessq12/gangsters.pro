<?php

namespace Tests\Unit\Application\Shared\ActivityLog;

use App\Application\Shared\ActivityLog\DomainEventToActivityMapper;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Event\OrderAdminEdited;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DomainEventToActivityMapperTest extends TestCase
{
    public function test_map_order_placed(): void
    {
        $mapper = new DomainEventToActivityMapper;
        $entry = $mapper->map(new OrderPlaced(
            orderId: 10,
            branchId: 2,
            status: 'new',
            occurredAt: new DateTimeImmutable('2026-12-14T10:00:00+07:00'),
            actorEmployeeId: 7,
        ));

        $this->assertNotNull($entry);
        $this->assertSame('order', $entry->subjectType);
        $this->assertSame(10, $entry->subjectId);
        $this->assertSame('order.placed', $entry->action);
        $this->assertSame('employee', $entry->actorType);
        $this->assertSame(7, $entry->actorId);
        $this->assertSame('Заказ оформлен', $entry->payload['summary']);
    }

    public function test_map_status_changed_and_note(): void
    {
        $mapper = new DomainEventToActivityMapper;
        $status = $mapper->map(new OrderStatusChanged(
            orderId: 3,
            clientId: 1,
            status: 'preparing',
            fromStatus: 'confirmed',
            number: '001',
            occurredAt: new DateTimeImmutable('2026-12-14T11:00:00+07:00'),
            actorEmployeeId: null,
        ));
        $this->assertNotNull($status);
        $this->assertSame('order.status_changed', $status->action);
        $this->assertSame('system', $status->actorType);

        $note = $mapper->map(new OrderNoteAdded(
            orderId: 3,
            branchId: 2,
            note: [
                'id' => 9,
                'body' => 'тест',
                'author_employee_id' => 4,
                'author_name' => 'Анна',
                'author_role' => 'administrator',
                'source' => 'staff',
                'created_at' => '2026-12-14T11:01:00+07:00',
            ],
            actorEmployeeId: 4,
            occurredAt: new DateTimeImmutable('2026-12-14T11:01:00+07:00'),
        ));
        $this->assertNotNull($note);
        $this->assertSame('order.note_added', $note->action);
        $this->assertSame(4, $note->actorId);
    }

    public function test_map_admin_edited_and_kitchen_and_delivery(): void
    {
        $mapper = new DomainEventToActivityMapper;

        $edited = $mapper->map(new OrderAdminEdited(
            orderId: 5,
            changes: [['field' => 'lines', 'old' => [], 'new' => [['id' => 1]]]],
            actorEmployeeId: 2,
        ));
        $this->assertNotNull($edited);
        $this->assertSame('order.admin_updated', $edited->action);

        $started = $mapper->map(new KitchenTicketStarted(
            orderId: 5,
            ticketId: 88,
            startedAt: new DateTimeImmutable('2026-12-14T12:00:00+07:00'),
            employeeId: 11,
        ));
        $this->assertNotNull($started);
        $this->assertSame('production.ticket_started', $started->action);

        $settled = $mapper->map(new RouteStopSettled(
            routeSheetId: 1,
            orderId: 5,
            outcome: RouteStopSettled::OUTCOME_DELIVERED,
            paymentMethod: 'cash',
            authorEmployeeId: 3,
        ));
        $this->assertNotNull($settled);
        $this->assertSame('delivery.stop_settled', $settled->action);

        $taken = $mapper->mapMany(new RouteSheetTaken(
            routeSheetId: 1,
            orderIds: [5, 6],
            courierId: 9,
            actorEmployeeId: 3,
        ));
        $this->assertCount(2, $taken);
        $this->assertSame('delivery.route_taken', $taken[0]->action);
        $this->assertSame(5, $taken[0]->subjectId);
        $this->assertSame(6, $taken[1]->subjectId);
    }
}
