<?php

namespace Tests\Unit\Application\Order\Analytics;

use App\Application\Order\Analytics\AggregateOwnerOrderAnalytics;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class AggregateOwnerOrderAnalyticsTest extends TestCase
{
    public function test_volume_gmv_mix_and_rates(): void
    {
        $aggregator = new AggregateOwnerOrderAnalytics;
        $result = $aggregator->aggregate([
            $this->fact(
                status: 'delivered',
                deliveryType: 'courier',
                scheduledAt: null,
                total: 100_000,
                fee: 200_00,
                created: '2026-12-13T10:00:00+07:00',
            ),
            $this->fact(
                status: 'cancelled',
                deliveryType: 'pickup',
                scheduledAt: '2026-12-14T18:00:00+07:00',
                total: 50_000,
                fee: 0,
                created: '2026-12-13T11:00:00+07:00',
            ),
            $this->fact(
                status: 'written_off',
                deliveryType: 'courier',
                scheduledAt: null,
                total: 80_000,
                fee: 150_00,
                created: '2026-12-13T12:00:00+07:00',
            ),
            $this->fact(
                status: 'delivered',
                deliveryType: 'pickup',
                scheduledAt: null,
                total: 70_000,
                fee: 0,
                created: '2026-12-13T13:00:00+07:00',
            ),
        ], orderBudgetMinutes: 90, cookBudgetMinutes: 30);

        $this->assertSame(4, $result['volume']['orders_count']);
        $this->assertSame(300_000, $result['money']['gmv_kopecks']);
        $this->assertSame(75_000, $result['money']['average_check_kopecks']);
        $this->assertSame(350_00, $result['money']['delivery_fee_kopecks']);

        $this->assertSame(1, $result['outcomes']['cancelled_count']);
        $this->assertSame(1, $result['outcomes']['written_off_count']);
        $this->assertSame(0.25, $result['outcomes']['cancelled_rate']);
        $this->assertSame(0.25, $result['outcomes']['written_off_rate']);

        $this->assertSame(3, $result['mix']['asap_count']);
        $this->assertSame(1, $result['mix']['preorder_count']);
        $this->assertSame(2, $result['mix']['pickup_count']);
        $this->assertSame(2, $result['mix']['courier_count']);
    }

    public function test_sla_from_phase_marks(): void
    {
        $aggregator = new AggregateOwnerOrderAnalytics;
        $result = $aggregator->aggregate([
            $this->fact(
                status: 'delivered',
                deliveryType: 'courier',
                scheduledAt: null,
                total: 100_000,
                fee: 0,
                created: '2026-12-13T10:00:00+07:00',
                releasedAt: '2026-12-13T10:05:00+07:00',
                marks: [
                    'confirmed' => '2026-12-13T10:05:00+07:00',
                    'preparing' => '2026-12-13T10:10:00+07:00',
                    'ready' => '2026-12-13T10:50:00+07:00',
                    'delivered' => '2026-12-13T12:00:00+07:00',
                ],
            ),
            $this->fact(
                status: 'delivered',
                deliveryType: 'courier',
                scheduledAt: null,
                total: 90_000,
                fee: 0,
                created: '2026-12-13T11:00:00+07:00',
                releasedAt: '2026-12-13T11:02:00+07:00',
                marks: [
                    'confirmed' => '2026-12-13T11:02:00+07:00',
                    'preparing' => '2026-12-13T11:05:00+07:00',
                    'ready' => '2026-12-13T11:20:00+07:00',
                    'delivered' => '2026-12-13T11:40:00+07:00',
                ],
            ),
        ], orderBudgetMinutes: 90, cookBudgetMinutes: 30);

        // cycle: 120 мин и 40 мин → avg 80
        $this->assertSame(2, $result['sla']['sample_cycle_count']);
        $this->assertSame(80.0, $result['sla']['average_cycle_minutes']);

        // confirm: 5 и 2 → avg 3.5
        $this->assertSame(2, $result['sla']['sample_confirm_count']);
        $this->assertSame(3.5, $result['sla']['average_confirm_minutes']);

        // cook: 40 и 15 → avg 27.5; one over 30
        $this->assertSame(2, $result['sla']['sample_cook_count']);
        $this->assertSame(27.5, $result['sla']['average_cook_minutes']);
        $this->assertSame(1, $result['sla']['cook_over_sla_count']);

        // fulfillment: release→delivered 115 мин (>90) и 38 мин → 1 over
        $this->assertSame(1, $result['sla']['fulfillment_over_sla_count']);
    }

    public function test_empty_period(): void
    {
        $result = (new AggregateOwnerOrderAnalytics)->aggregate([]);

        $this->assertSame(0, $result['volume']['orders_count']);
        $this->assertNull($result['money']['average_check_kopecks']);
        $this->assertSame(0.0, $result['outcomes']['cancelled_rate']);
        $this->assertNull($result['sla']['average_cycle_minutes']);
    }

    /**
     * @param  array<string, string>|null  $marks
     * @return array<string, mixed>
     */
    private function fact(
        string $status,
        string $deliveryType,
        ?string $scheduledAt,
        int $total,
        int $fee,
        string $created,
        ?string $releasedAt = null,
        ?array $marks = null,
    ): array {
        return [
            'status' => $status,
            'delivery_type' => $deliveryType,
            'scheduled_at' => $scheduledAt !== null ? new DateTimeImmutable($scheduledAt) : null,
            'total_kopecks' => $total,
            'delivery_fee_kopecks' => $fee,
            'created_at' => new DateTimeImmutable($created),
            'released_at' => $releasedAt !== null ? new DateTimeImmutable($releasedAt) : null,
            'phase_marks' => $marks,
        ];
    }
}
