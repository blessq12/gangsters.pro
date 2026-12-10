<?php

namespace Tests\Unit\Application\Analytics;

use App\Application\Analytics\ComputeOrderSla;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ComputeOrderSlaTest extends TestCase
{
    private FakeOrderTransitionFactRepository $transitions;

    protected function setUp(): void
    {
        $this->transitions = new FakeOrderTransitionFactRepository;
    }

    public function test_asap_после_выпуска_считает_order_и_ticket_remaining(): void
    {
        $releasedAt = new DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $now = new DateTimeImmutable('2026-03-01T10:15:00+00:00');
        $this->transitions->seedReleasedAt(5, $releasedAt);

        $sla = $this->calculator()->compute(
            orderId: 5,
            status: OrderStatus::Preparing,
            scheduledAt: null,
            now: $now,
        );

        $this->assertSame($releasedAt->format(DATE_ATOM), $sla['released_at']);
        $this->assertSame(75 * 60, $sla['order_remaining_seconds']);
        $this->assertFalse($sla['order_overdue']);
        $this->assertSame(15 * 60, $sla['ticket_remaining_seconds']);
        $this->assertFalse($sla['ticket_overdue']);
    }

    public function test_overdue_после_дедлайна(): void
    {
        $releasedAt = new DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $now = new DateTimeImmutable('2026-03-01T12:00:00+00:00');
        $this->transitions->seedReleasedAt(8, $releasedAt);

        $sla = $this->calculator()->compute(
            orderId: 8,
            status: OrderStatus::Ready,
            scheduledAt: null,
            now: $now,
        );

        $this->assertTrue($sla['order_overdue']);
        $this->assertLessThan(0, $sla['order_remaining_seconds']);
        $this->assertTrue($sla['ticket_overdue']);
        $this->assertLessThan(0, $sla['ticket_remaining_seconds']);
    }

    public function test_confirmed_preorder_до_выпуска_считает_order_без_ticket(): void
    {
        $scheduledAt = new DateTimeImmutable('2026-03-01T13:00:00+00:00');
        $now = new DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $sla = $this->calculator()->compute(
            orderId: 3,
            status: OrderStatus::ConfirmedPreorder,
            scheduledAt: $scheduledAt,
            now: $now,
        );

        $this->assertNull($sla['released_at']);
        // scheduled - 90min - now = 13:00 - 1:30 - 10:00 = 1h30m = 5400s
        $this->assertSame(90 * 60, $sla['order_remaining_seconds']);
        $this->assertFalse($sla['order_overdue']);
        $this->assertNull($sla['ticket_remaining_seconds']);
        $this->assertFalse($sla['ticket_overdue']);
    }

    public function test_terminal_статус_гасит_счётчики(): void
    {
        $this->transitions->seedReleasedAt(1, new DateTimeImmutable('2026-03-01T10:00:00+00:00'));

        $sla = $this->calculator()->compute(
            orderId: 1,
            status: OrderStatus::Delivered,
            scheduledAt: null,
            now: new DateTimeImmutable('2026-03-01T11:00:00+00:00'),
        );

        $this->assertNull($sla['released_at']);
        $this->assertNull($sla['order_remaining_seconds']);
        $this->assertFalse($sla['order_overdue']);
        $this->assertNull($sla['ticket_remaining_seconds']);
        $this->assertFalse($sla['ticket_overdue']);
    }

    public function test_new_до_confirm_без_remaining(): void
    {
        $sla = $this->calculator()->compute(
            orderId: 2,
            status: OrderStatus::New,
            scheduledAt: null,
            now: new DateTimeImmutable('2026-03-01T11:00:00+00:00'),
        );

        $this->assertNull($sla['order_remaining_seconds']);
        $this->assertNull($sla['ticket_remaining_seconds']);
        $this->assertFalse($sla['order_overdue']);
        $this->assertFalse($sla['ticket_overdue']);
    }

    private function calculator(): ComputeOrderSla
    {
        return new ComputeOrderSla(
            transitions: $this->transitions,
            orderFulfillmentMinutes: 90,
            ticketCookMinutes: 30,
        );
    }
}

/**
 * @internal
 */
final class FakeOrderTransitionFactRepository implements OrderTransitionFactRepository
{
    /** @var array<int, DateTimeImmutable> */
    private array $releasedAt = [];

    public function seedReleasedAt(int $orderId, DateTimeImmutable $occurredAt): void
    {
        $this->releasedAt[$orderId] = $occurredAt;
    }

    public function record(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $occurredAt,
        ?int $actorEmployeeId = null,
        ?string $source = null,
    ): void {}

    public function findReleasedAtByOrderIds(array $orderIds): array
    {
        $map = [];
        foreach ($orderIds as $orderId) {
            $id = (int) $orderId;
            if (isset($this->releasedAt[$id])) {
                $map[$id] = $this->releasedAt[$id];
            }
        }

        return $map;
    }

    public function listReleasesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return [];
    }

    public function findFirstToStatusByOrderIds(array $orderIds, string $toStatus): array
    {
        return [];
    }
}