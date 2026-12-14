<?php

namespace Tests\Unit\Application\Order\Timing;

use App\Application\Order\Timing\ComputeOrderLifecycleTiming;
use App\Shared\ValueObject\PhaseMarks;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ComputeOrderLifecycleTimingTest extends TestCase
{
    public function test_courier_pipeline_phases(): void
    {
        $created = new DateTimeImmutable('2026-12-14T10:00:00+07:00');
        $activity = [
            $this->statusRow('confirmed', '2026-12-14T10:07:00+07:00'),
            $this->statusRow('preparing', '2026-12-14T10:10:00+07:00'),
            $this->statusRow('ready', '2026-12-14T10:40:00+07:00'),
            $this->statusRow('packed', '2026-12-14T10:45:00+07:00'),
            $this->statusRow('assigned_to_route', '2026-12-14T10:50:00+07:00'),
            $this->statusRow('in_transit', '2026-12-14T11:00:00+07:00'),
            $this->statusRow('delivered', '2026-12-14T11:25:00+07:00'),
        ];

        $result = (new ComputeOrderLifecycleTiming)->compute(
            createdAt: $created,
            activityRows: $activity,
            currentStatus: 'delivered',
            deliveryMethod: 'courier',
            paidAt: new DateTimeImmutable('2026-12-14T11:25:00+07:00'),
        );

        $this->assertTrue($result['is_complete']);
        $this->assertSame(85, $result['total_minutes']);

        $byId = [];
        foreach ($result['phases'] as $phase) {
            $byId[$phase['id']] = $phase;
        }

        $this->assertSame('done', $byId['confirmation']['state']);
        $this->assertSame(7, $byId['confirmation']['minutes']);
        $this->assertSame(3, $byId['awaiting_kitchen']['minutes']);
        $this->assertSame(30, $byId['cooking']['minutes']);
        $this->assertSame(5, $byId['packing']['minutes']);
        $this->assertSame(5, $byId['routing']['minutes']);
        $this->assertSame(10, $byId['handover']['minutes']);
        $this->assertSame(25, $byId['delivery']['minutes']);
        $this->assertSame('skipped', $byId['pickup']['state']);
        $this->assertSame('done', $byId['payment']['state']);
    }

    public function test_pickup_skips_delivery_phases(): void
    {
        $created = new DateTimeImmutable('2026-12-14T12:00:00+07:00');
        $activity = [
            $this->statusRow('confirmed', '2026-12-14T12:05:00+07:00'),
            $this->statusRow('preparing', '2026-12-14T12:06:00+07:00'),
            $this->statusRow('ready', '2026-12-14T12:20:00+07:00'),
            $this->statusRow('packed', '2026-12-14T12:22:00+07:00'),
            [
                'action' => 'order.picked_up',
                'occurred_at' => '2026-12-14T12:30:00+07:00',
                'payload' => [],
            ],
        ];

        $result = (new ComputeOrderLifecycleTiming)->compute(
            createdAt: $created,
            activityRows: $activity,
            currentStatus: 'delivered',
            deliveryMethod: 'pickup',
        );

        $byId = [];
        foreach ($result['phases'] as $phase) {
            $byId[$phase['id']] = $phase;
        }

        $this->assertSame('done', $byId['pickup']['state']);
        $this->assertSame(8, $byId['pickup']['minutes']);
        $this->assertSame('skipped', $byId['routing']['state']);
        $this->assertSame('skipped', $byId['delivery']['state']);
    }

    public function test_active_confirmation_phase(): void
    {
        $created = new DateTimeImmutable('2026-12-14T15:00:00+07:00');
        $now = new DateTimeImmutable('2026-12-14T15:12:00+07:00');

        $result = (new ComputeOrderLifecycleTiming)->compute(
            createdAt: $created,
            activityRows: [],
            currentStatus: 'new',
            now: $now,
        );

        $confirmation = null;
        foreach ($result['phases'] as $phase) {
            if ($phase['id'] === 'confirmation') {
                $confirmation = $phase;
            }
        }
        $this->assertNotNull($confirmation);
        $this->assertSame('active', $confirmation['state']);
        $this->assertSame(12, $confirmation['minutes']);
        $this->assertFalse($result['is_complete']);
        $this->assertSame(12, $result['total_minutes']);
    }

    public function test_phase_marks_preferred_over_activity_for_same_key(): void
    {
        $created = new DateTimeImmutable('2026-12-14T10:00:00+07:00');
        $marks = PhaseMarks::empty()
            ->markOnce('confirmed', new DateTimeImmutable('2026-12-14T10:05:00+07:00'))
            ->markOnce('preparing', new DateTimeImmutable('2026-12-14T10:08:00+07:00'))
            ->markOnce('ready', new DateTimeImmutable('2026-12-14T10:20:00+07:00'))
            ->markOnce('packed', new DateTimeImmutable('2026-12-14T10:22:00+07:00'))
            ->markOnce('delivered', new DateTimeImmutable('2026-12-14T10:30:00+07:00'));

        $activity = [
            $this->statusRow('confirmed', '2026-12-14T10:07:00+07:00'),
            $this->statusRow('preparing', '2026-12-14T10:10:00+07:00'),
        ];

        $result = (new ComputeOrderLifecycleTiming)->compute(
            createdAt: $created,
            activityRows: $activity,
            currentStatus: 'delivered',
            deliveryMethod: 'pickup',
            phaseMarks: $marks,
        );

        $byId = [];
        foreach ($result['phases'] as $phase) {
            $byId[$phase['id']] = $phase;
        }

        $this->assertSame(5, $byId['confirmation']['minutes']);
        $this->assertSame(3, $byId['awaiting_kitchen']['minutes']);
        $this->assertSame(12, $byId['cooking']['minutes']);
        $this->assertSame(8, $byId['pickup']['minutes']);
    }

    /**
     * @return array{action: string, occurred_at: string, payload: array<string, mixed>}
     */
    private function statusRow(string $to, string $at): array
    {
        return [
            'action' => 'order.status_changed',
            'occurred_at' => $at,
            'payload' => [
                'after' => ['status' => $to],
                'consequences' => ['status' => $to],
            ],
        ];
    }
}
