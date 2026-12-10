<?php

namespace App\Application\Analytics\Query;

use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use App\Shared\Sla\OrderFulfillmentMinutes;
use DateTimeImmutable;
use Illuminate\Container\Container;

/**
 * Сводка SLA из ANA_order_transitions (только read Analytics).
 */
final class GetSlaSummaryUseCase
{
    public function __construct(
        private readonly OrderTransitionFactRepository $transitions,
    ) {}

    /**
     * @return array{
     *     order_budget_minutes: int,
     *     ticket_budget_minutes: int,
     *     released_count: int,
     *     delivered_count: int,
     *     order_over_sla_count: int,
     *     cook_over_sla_count: int,
     *     open_over_order_sla_count: int
     * }
     */
    public function execute(DateTimeImmutable $from, DateTimeImmutable $to, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable;
        $orderBudget = OrderFulfillmentMinutes::resolve();
        $ticketBudget = $this->ticketBudgetMinutes();
        $orderBudgetSeconds = $orderBudget * 60;
        $ticketBudgetSeconds = $ticketBudget * 60;

        $releases = $this->transitions->listReleasesBetween($from, $to);
        $orderIds = array_map(static fn (array $row): int => $row['order_id'], $releases);

        $readyAt = $this->transitions->findFirstToStatusByOrderIds($orderIds, 'ready');
        $deliveredAt = $this->transitions->findFirstToStatusByOrderIds($orderIds, 'delivered');

        $deliveredCount = 0;
        $orderOver = 0;
        $cookOver = 0;
        $openOver = 0;

        foreach ($releases as $row) {
            $orderId = $row['order_id'];
            $releasedAt = $row['released_at'];
            $delivered = $deliveredAt[$orderId] ?? null;
            $ready = $readyAt[$orderId] ?? null;

            if ($delivered !== null) {
                $deliveredCount++;
                if ($delivered->getTimestamp() - $releasedAt->getTimestamp() > $orderBudgetSeconds) {
                    $orderOver++;
                }
            } elseif ($now->getTimestamp() - $releasedAt->getTimestamp() > $orderBudgetSeconds) {
                $openOver++;
            }

            if ($ready !== null) {
                if ($ready->getTimestamp() - $releasedAt->getTimestamp() > $ticketBudgetSeconds) {
                    $cookOver++;
                }
            }
        }

        return [
            'order_budget_minutes' => $orderBudget,
            'ticket_budget_minutes' => $ticketBudget,
            'released_count' => count($releases),
            'delivered_count' => $deliveredCount,
            'order_over_sla_count' => $orderOver,
            'cook_over_sla_count' => $cookOver,
            'open_over_order_sla_count' => $openOver,
        ];
    }

    private function ticketBudgetMinutes(): int
    {
        $container = Container::getInstance();
        if (! $container->bound('config')) {
            return 30;
        }

        return max(0, (int) config('sla.ticket_cook_minutes', 30));
    }
}
