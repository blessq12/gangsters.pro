<?php

namespace Tests\Unit\Application\Order;

use App\Application\Order\Sla\ComputeOrderSla;
use App\Domain\Core\Order\Enum\OrderStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ComputeOrderSlaTest extends TestCase
{
    public function test_asap_после_выпуска_считает_order_и_ticket_remaining(): void
    {
        $releasedAt = new DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $now = new DateTimeImmutable('2026-03-01T10:15:00+00:00');

        $sla = $this->calculator()->compute(
            status: OrderStatus::Preparing,
            scheduledAt: null,
            releasedAt: $releasedAt,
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

        $sla = $this->calculator()->compute(
            status: OrderStatus::Ready,
            scheduledAt: null,
            releasedAt: $releasedAt,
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
            status: OrderStatus::ConfirmedPreorder,
            scheduledAt: $scheduledAt,
            releasedAt: null,
            now: $now,
        );

        $this->assertNull($sla['released_at']);
        $this->assertSame(90 * 60, $sla['order_remaining_seconds']);
        $this->assertFalse($sla['order_overdue']);
        $this->assertNull($sla['ticket_remaining_seconds']);
        $this->assertFalse($sla['ticket_overdue']);
    }

    public function test_terminal_статус_гасит_счётчики(): void
    {
        $sla = $this->calculator()->compute(
            status: OrderStatus::Delivered,
            scheduledAt: null,
            releasedAt: new DateTimeImmutable('2026-03-01T10:00:00+00:00'),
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
            status: OrderStatus::New,
            scheduledAt: null,
            releasedAt: null,
            now: new DateTimeImmutable('2026-03-01T11:00:00+00:00'),
        );

        $this->assertNull($sla['order_remaining_seconds']);
        $this->assertNull($sla['ticket_remaining_seconds']);
        $this->assertFalse($sla['order_overdue']);
        $this->assertFalse($sla['ticket_overdue']);
    }

    public function test_после_release_без_штампа_пустой_payload(): void
    {
        $sla = $this->calculator()->compute(
            status: OrderStatus::Confirmed,
            scheduledAt: null,
            releasedAt: null,
            now: new DateTimeImmutable('2026-03-01T11:00:00+00:00'),
        );

        $this->assertNull($sla['released_at']);
        $this->assertNull($sla['order_remaining_seconds']);
        $this->assertNull($sla['ticket_remaining_seconds']);
    }

    private function calculator(): ComputeOrderSla
    {
        return new ComputeOrderSla(
            orderFulfillmentMinutes: 90,
            ticketCookMinutes: 30,
        );
    }
}
