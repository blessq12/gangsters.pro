<?php

namespace Tests\Infrastructure\Analytics;

use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use App\Infrastructure\Analytics\Listener\RecordOrderTransitionOnStatusChanged;
use DateTimeImmutable;
use Tests\TestCase;

final class RecordOrderTransitionListenerTest extends TestCase
{
    public function test_status_changed_пишет_один_факт(): void
    {
        $repo = new InMemoryOrderTransitionFactRepository;
        $listener = new RecordOrderTransitionOnStatusChanged($repo);

        $occurredAt = new DateTimeImmutable('2026-02-01T10:00:00+00:00');
        $event = new OrderStatusChanged(
            orderId: 42,
            clientId: 5,
            status: 'preparing',
            fromStatus: 'confirmed',
            number: 'ORD-0042-26',
            occurredAt: $occurredAt,
        );

        $listener->handle($event);

        $this->assertCount(1, $repo->rows);
        $this->assertSame(42, $repo->rows[0]['order_id']);
        $this->assertSame('confirmed', $repo->rows[0]['from_status']);
        $this->assertSame('preparing', $repo->rows[0]['to_status']);
        $this->assertEquals($occurredAt, $repo->rows[0]['occurred_at']);
    }

    public function test_повторный_handle_идемпотентен(): void
    {
        $repo = new InMemoryOrderTransitionFactRepository;
        $listener = new RecordOrderTransitionOnStatusChanged($repo);

        $event = new OrderStatusChanged(
            orderId: 7,
            clientId: null,
            status: 'ready',
            fromStatus: 'preparing',
            number: 'ORD-0007-26',
            occurredAt: new DateTimeImmutable('2026-02-01T11:00:00+00:00'),
        );

        $listener->handle($event);
        $listener->handle($event);

        $this->assertCount(1, $repo->rows);
    }

    public function test_throwing_repository_не_пробрасывает_исключение(): void
    {
        $repo = new ThrowingOrderTransitionFactRepository;
        $listener = new RecordOrderTransitionOnStatusChanged($repo);

        $listener->handle(new OrderStatusChanged(
            orderId: 1,
            clientId: null,
            status: 'confirmed_preorder',
            fromStatus: 'preorder',
            number: 'ORD-0001-26',
            occurredAt: new DateTimeImmutable('2026-02-01T12:00:00+00:00'),
        ));

        $this->addToAssertionCount(1);
    }
}

/**
 * @internal
 */
final class InMemoryOrderTransitionFactRepository implements OrderTransitionFactRepository
{
    /** @var list<array{order_id: int, from_status: string, to_status: string, occurred_at: DateTimeImmutable, actor_employee_id: int|null, source: string|null}> */
    public array $rows = [];

    public function record(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $occurredAt,
        ?int $actorEmployeeId = null,
        ?string $source = null,
    ): void {
        foreach ($this->rows as $row) {
            if (
                $row['order_id'] === $orderId
                && $row['from_status'] === $fromStatus
                && $row['to_status'] === $toStatus
                && $row['occurred_at'] == $occurredAt
            ) {
                return;
            }
        }

        $this->rows[] = [
            'order_id' => $orderId,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'occurred_at' => $occurredAt,
            'actor_employee_id' => $actorEmployeeId,
            'source' => $source,
        ];
    }

    public function findReleasedAtByOrderIds(array $orderIds): array
    {
        $map = [];
        foreach ($this->rows as $row) {
            if ($row['to_status'] !== 'confirmed') {
                continue;
            }
            $orderId = $row['order_id'];
            if (
                in_array($orderId, $orderIds, true)
                && (! isset($map[$orderId]) || $row['occurred_at'] < $map[$orderId])
            ) {
                $map[$orderId] = $row['occurred_at'];
            }
        }

        return $map;
    }

    public function listReleasesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $out = [];
        $seen = [];
        foreach ($this->rows as $row) {
            if ($row['to_status'] !== 'confirmed') {
                continue;
            }
            if ($row['occurred_at'] < $from || $row['occurred_at'] > $to) {
                continue;
            }
            $orderId = $row['order_id'];
            if (isset($seen[$orderId])) {
                continue;
            }
            $seen[$orderId] = true;
            $out[] = [
                'order_id' => $orderId,
                'released_at' => $row['occurred_at'],
            ];
        }

        return $out;
    }

    public function findFirstToStatusByOrderIds(array $orderIds, string $toStatus): array
    {
        $map = [];
        foreach ($this->rows as $row) {
            if ($row['to_status'] !== $toStatus) {
                continue;
            }
            $orderId = $row['order_id'];
            if (
                in_array($orderId, $orderIds, true)
                && (! isset($map[$orderId]) || $row['occurred_at'] < $map[$orderId])
            ) {
                $map[$orderId] = $row['occurred_at'];
            }
        }

        return $map;
    }
}
