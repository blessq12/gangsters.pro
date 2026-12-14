<?php

namespace Tests\Unit\Application\Shared\ActivityLog;

use App\Application\Shared\ActivityLog\ActivityActorResolver;
use App\Application\Shared\ActivityLog\ActivityEntry;
use App\Application\Shared\ActivityLog\DomainEventToActivityMapper;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Order\Event\OrderAdminEdited;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Core\Order\Event\OrderPlaced;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Domain\Supporting\Payment\Event\PaymentPaid;
use App\Domain\Supporting\Payment\Event\PaymentRefunded;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DomainEventToActivityMapperTest extends TestCase
{
    public function test_order_placed_client_vs_admin(): void
    {
        $mapper = new DomainEventToActivityMapper($this->resolver());

        $client = $mapper->map(new OrderPlaced(
            orderId: 10,
            branchId: 2,
            status: 'new',
            occurredAt: new DateTimeImmutable('2026-12-14T10:00:00+07:00'),
            actorEmployeeId: null,
        ));
        $this->assertNotNull($client);
        $this->assertSame(ActivityEntry::ACTOR_CLIENT, $client->actorType);
        $this->assertSame('Заказ создан: клиент', $client->payload['summary']);

        $admin = $mapper->map(new OrderPlaced(
            orderId: 11,
            branchId: 2,
            status: 'new',
            occurredAt: new DateTimeImmutable('2026-12-14T10:00:00+07:00'),
            actorEmployeeId: 7,
        ));
        $this->assertNotNull($admin);
        $this->assertSame(ActivityEntry::ACTOR_ADMINISTRATOR, $admin->actorType);
        $this->assertSame(7, $admin->actorId);
        $this->assertSame('Заказ создан: администратор (Анна)', $admin->payload['summary']);
    }

    public function test_kitchen_and_status_and_note(): void
    {
        $mapper = new DomainEventToActivityMapper($this->resolver());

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
        $this->assertSame(ActivityEntry::ACTOR_SYSTEM, $status->actorType);
        $this->assertStringContainsString('система', $status->payload['summary']);

        $started = $mapper->map(new KitchenTicketStarted(
            orderId: 5,
            ticketId: 88,
            startedAt: new DateTimeImmutable('2026-12-14T12:00:00+07:00'),
            employeeId: 11,
        ));
        $this->assertNotNull($started);
        $this->assertSame(ActivityEntry::ACTOR_KITCHEN, $started->actorType);
        $this->assertSame('Кухня взяла в работу: кухня (Повар)', $started->payload['summary']);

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
        $this->assertSame('Добавлена заметка: администратор (Анна)', $note->payload['summary']);
    }

    public function test_delivery_and_admin_edit(): void
    {
        $mapper = new DomainEventToActivityMapper($this->resolver());

        $edited = $mapper->map(new OrderAdminEdited(
            orderId: 5,
            changes: [['field' => 'lines', 'old' => [], 'new' => [['id' => 1]]]],
            actorEmployeeId: 2,
        ));
        $this->assertNotNull($edited);
        $this->assertSame('order.admin_updated', $edited->action);
        $this->assertStringContainsString('администратор', $edited->payload['summary']);

        $settled = $mapper->map(new RouteStopSettled(
            routeSheetId: 1,
            orderId: 5,
            outcome: RouteStopSettled::OUTCOME_DELIVERED,
            paymentMethod: 'cash',
            authorEmployeeId: 9,
        ));
        $this->assertNotNull($settled);
        $this->assertSame(ActivityEntry::ACTOR_COURIER, $settled->actorType);

        $taken = $mapper->mapMany(new RouteSheetTaken(
            routeSheetId: 1,
            orderIds: [5, 6],
            courierId: 9,
            actorEmployeeId: null,
        ));
        $this->assertCount(2, $taken);
        $this->assertSame(ActivityEntry::ACTOR_COURIER, $taken[0]->actorType);
        $this->assertSame(9, $taken[0]->actorId);
    }

    public function test_payment_paid_and_refunded(): void
    {
        $mapper = new DomainEventToActivityMapper($this->resolver());

        $paid = $mapper->map(new PaymentPaid(
            paymentId: 3,
            orderId: 12,
            paidAt: new DateTimeImmutable('2026-12-14T16:00:00+07:00'),
        ));
        $this->assertNotNull($paid);
        $this->assertSame('payment.paid', $paid->action);
        $this->assertSame(12, $paid->subjectId);
        $this->assertSame(ActivityEntry::ACTOR_SYSTEM, $paid->actorType);

        $refunded = $mapper->map(new PaymentRefunded(
            paymentId: 3,
            orderId: 12,
            refundedAt: new DateTimeImmutable('2026-12-14T16:30:00+07:00'),
        ));
        $this->assertNotNull($refunded);
        $this->assertSame('payment.refunded', $refunded->action);
    }

    private function resolver(): ActivityActorResolver
    {
        return new class implements ActivityActorResolver
        {
            public function resolveEmployee(?int $employeeId, array $preferRoles = []): ?array
            {
                if ($employeeId === null || $employeeId < 1) {
                    return null;
                }

                // Эмулируем роли сотрудников: 11=kitchen, 9=courier, остальные=administrator.
                $owned = match ($employeeId) {
                    11 => ['kitchen'],
                    9 => ['courier'],
                    default => ['administrator'],
                };

                $type = ActivityEntry::ACTOR_ADMINISTRATOR;
                foreach ($preferRoles as $prefer) {
                    if (in_array($prefer, $owned, true)) {
                        $type = match ($prefer) {
                            'kitchen' => ActivityEntry::ACTOR_KITCHEN,
                            'courier' => ActivityEntry::ACTOR_COURIER,
                            'owner' => ActivityEntry::ACTOR_OWNER,
                            default => ActivityEntry::ACTOR_ADMINISTRATOR,
                        };
                        break;
                    }
                }

                $name = match ($type) {
                    ActivityEntry::ACTOR_KITCHEN => 'Повар',
                    ActivityEntry::ACTOR_COURIER => 'Курьер',
                    default => 'Анна',
                };

                return [
                    'type' => $type,
                    'id' => $employeeId,
                    'name' => $name,
                    'label' => ActivityEntry::actorLabel($type),
                ];
            }

            public function client(): array
            {
                return [
                    'type' => ActivityEntry::ACTOR_CLIENT,
                    'id' => 0,
                    'name' => null,
                    'label' => ActivityEntry::actorLabel(ActivityEntry::ACTOR_CLIENT),
                ];
            }

            public function system(): array
            {
                return [
                    'type' => ActivityEntry::ACTOR_SYSTEM,
                    'id' => 0,
                    'name' => null,
                    'label' => ActivityEntry::actorLabel(ActivityEntry::ACTOR_SYSTEM),
                ];
            }
        };
    }
}
