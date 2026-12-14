<?php

namespace Tests\Unit\Application\Order\Analytics;

use App\Application\Order\Analytics\AggregateOwnerOrderAnalytics;
use App\Application\Order\Port\OwnerAnalyticsPort;
use App\Application\Order\Query\GetOwnerAnalyticsUseCase;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GetOwnerAnalyticsUseCaseTest extends TestCase
{
    public function test_wires_period_and_aggregates(): void
    {
        $port = new class implements OwnerAnalyticsPort
        {
            /** @var array{from?: string, to?: string, branch?: int|null} */
            public array $captured = [];

            public function listOrderFacts(
                DateTimeImmutable $createdFrom,
                DateTimeImmutable $createdTo,
                ?int $branchId = null,
            ): array {
                $this->captured = [
                    'from' => $createdFrom->format('Y-m-d H:i:s'),
                    'to' => $createdTo->format('Y-m-d H:i:s'),
                    'branch' => $branchId,
                ];

                return [
                    [
                        'status' => 'delivered',
                        'delivery_type' => 'courier',
                        'scheduled_at' => null,
                        'total_kopecks' => 120_000,
                        'delivery_fee_kopecks' => 200_00,
                        'created_at' => new DateTimeImmutable('2026-12-13T12:00:00+07:00'),
                        'released_at' => new DateTimeImmutable('2026-12-13T12:05:00+07:00'),
                        'phase_marks' => [
                            'confirmed' => '2026-12-13T12:05:00+07:00',
                            'delivered' => '2026-12-13T13:00:00+07:00',
                        ],
                    ],
                ];
            }
        };

        $useCase = new GetOwnerAnalyticsUseCase(
            orders: $port,
            aggregator: new AggregateOwnerOrderAnalytics,
            timezone: 'Asia/Tomsk',
            orderBudgetMinutes: 90,
            cookBudgetMinutes: 30,
        );
        $now = new DateTimeImmutable('2026-12-14T16:00:00+07:00');
        $result = $useCase->execute('yesterday', branchId: 3, now: $now);

        $this->assertSame('yesterday', $result['period']['key']);
        $this->assertSame('Asia/Tomsk', $result['period']['timezone']);
        $this->assertSame(3, $result['branch_id']);
        $this->assertSame(1, $result['volume']['orders_count']);
        $this->assertSame(120_000, $result['money']['gmv_kopecks']);
        $this->assertSame('2026-12-13 00:00:00', $port->captured['from']);
        $this->assertSame('2026-12-13 23:59:59', $port->captured['to']);
        $this->assertSame(3, $port->captured['branch']);
    }
}
