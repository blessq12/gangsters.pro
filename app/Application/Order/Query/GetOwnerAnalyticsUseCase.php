<?php

namespace App\Application\Order\Query;

use App\Application\Order\Analytics\AggregateOwnerOrderAnalytics;
use App\Application\Order\Analytics\OwnerAnalyticsPeriod;
use App\Application\Order\Port\OwnerAnalyticsPort;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Owner analytics v1: Application query поверх ORD_orders + phase_marks.
 */
final class GetOwnerAnalyticsUseCase
{
    public function __construct(
        private readonly OwnerAnalyticsPort $orders,
        private readonly AggregateOwnerOrderAnalytics $aggregator,
        private readonly string $timezone = 'UTC',
        private readonly int $orderBudgetMinutes = 90,
        private readonly int $cookBudgetMinutes = 30,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        string $periodKey,
        ?int $branchId = null,
        ?DateTimeImmutable $now = null,
    ): array {
        if (! OwnerAnalyticsPeriod::isValid($periodKey)) {
            throw new InvalidArgumentException('Неизвестный срез периода: '.$periodKey);
        }

        $timezone = new DateTimeZone($this->timezone !== '' ? $this->timezone : 'UTC');
        $period = OwnerAnalyticsPeriod::resolve($periodKey, $now, $timezone);
        $normalizedBranch = $branchId !== null && $branchId > 0 ? $branchId : null;

        $facts = $this->orders->listOrderFacts(
            $period['from'],
            $period['to'],
            $normalizedBranch,
        );

        $metrics = $this->aggregator->aggregate(
            $facts,
            orderBudgetMinutes: max(0, $this->orderBudgetMinutes),
            cookBudgetMinutes: max(0, $this->cookBudgetMinutes),
        );

        return [
            'period' => [
                'key' => $period['key'],
                'from' => $period['from']->format(DATE_ATOM),
                'to' => $period['to']->format(DATE_ATOM),
                'timezone' => $timezone->getName(),
            ],
            'branch_id' => $normalizedBranch,
            ...$metrics,
        ];
    }
}
