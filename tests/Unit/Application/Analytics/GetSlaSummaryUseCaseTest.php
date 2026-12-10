<?php

namespace Tests\Unit\Application\Analytics;

use App\Application\Analytics\Query\GetSlaSummaryUseCase;
use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GetSlaSummaryUseCaseTest extends TestCase
{
    public function test_считает_over_sla_по_переходам(): void
    {
        $repo = new class implements OrderTransitionFactRepository
        {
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
                return [];
            }

            public function listReleasesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
            {
                return [
                    ['order_id' => 1, 'released_at' => new DateTimeImmutable('2026-12-10 10:00:00')],
                    ['order_id' => 2, 'released_at' => new DateTimeImmutable('2026-12-10 11:00:00')],
                ];
            }

            public function findFirstToStatusByOrderIds(array $orderIds, string $toStatus): array
            {
                if ($toStatus === 'delivered') {
                    return [
                        1 => new DateTimeImmutable('2026-12-10 12:00:00'), // 120 мин > 90
                        2 => new DateTimeImmutable('2026-12-10 11:40:00'), // 40 мин
                    ];
                }
                if ($toStatus === 'ready') {
                    return [
                        1 => new DateTimeImmutable('2026-12-10 10:45:00'), // 45 > 30
                        2 => new DateTimeImmutable('2026-12-10 11:20:00'), // 20
                    ];
                }

                return [];
            }
        };

        $summary = (new GetSlaSummaryUseCase($repo))->execute(
            new DateTimeImmutable('2026-12-10 00:00:00'),
            new DateTimeImmutable('2026-12-10 23:59:59'),
            new DateTimeImmutable('2026-12-10 18:00:00'),
        );

        $this->assertSame(2, $summary['released_count']);
        $this->assertSame(2, $summary['delivered_count']);
        $this->assertSame(1, $summary['order_over_sla_count']);
        $this->assertSame(1, $summary['cook_over_sla_count']);
        $this->assertSame(0, $summary['open_over_order_sla_count']);
    }
}
