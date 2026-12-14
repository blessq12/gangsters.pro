<?php

namespace App\Application\Order\Analytics;

use DateTimeImmutable;

/**
 * Чистая агрегация фактов ORD_orders (+ phase_marks) за период.
 *
 * Не ходит в ActivityLog — только stamps заказа.
 *
 * @phpstan-type OrderFact array{
 *     status: string,
 *     delivery_type: string,
 *     scheduled_at: DateTimeImmutable|null,
 *     total_kopecks: int,
 *     delivery_fee_kopecks?: int,
 *     created_at: DateTimeImmutable,
 *     released_at: DateTimeImmutable|null,
 *     phase_marks: array<string, string>|null
 * }
 */
final class AggregateOwnerOrderAnalytics
{
    /**
     * @param  list<OrderFact>  $orders
     * @return array{
     *     volume: array{orders_count: int},
     *     money: array{
     *         gmv_kopecks: int,
     *         average_check_kopecks: int|null,
     *         delivery_fee_kopecks: int
     *     },
     *     outcomes: array{
     *         cancelled_count: int,
     *         written_off_count: int,
     *         cancelled_rate: float,
     *         written_off_rate: float
     *     },
     *     mix: array{
     *         asap_count: int,
     *         preorder_count: int,
     *         pickup_count: int,
     *         courier_count: int
     *     },
     *     sla: array{
     *         order_budget_minutes: int,
     *         cook_budget_minutes: int,
     *         sample_cycle_count: int,
     *         average_cycle_minutes: float|null,
     *         sample_confirm_count: int,
     *         average_confirm_minutes: float|null,
     *         sample_cook_count: int,
     *         average_cook_minutes: float|null,
     *         fulfillment_over_sla_count: int,
     *         cook_over_sla_count: int
     *     }
     * }
     */
    public function aggregate(
        array $orders,
        int $orderBudgetMinutes = 90,
        int $cookBudgetMinutes = 30,
    ): array {
        $ordersCount = count($orders);
        $gmv = 0;
        $deliveryFees = 0;
        $cancelled = 0;
        $writtenOff = 0;
        $asap = 0;
        $preorder = 0;
        $pickup = 0;
        $courier = 0;

        $cycleSum = 0;
        $cycleN = 0;
        $confirmSum = 0;
        $confirmN = 0;
        $cookSum = 0;
        $cookN = 0;
        $fulfillmentOver = 0;
        $cookOver = 0;

        $orderBudgetSeconds = max(0, $orderBudgetMinutes) * 60;
        $cookBudgetSeconds = max(0, $cookBudgetMinutes) * 60;

        foreach ($orders as $order) {
            $gmv += (int) $order['total_kopecks'];
            $deliveryFees += (int) ($order['delivery_fee_kopecks'] ?? 0);

            $status = (string) $order['status'];
            if ($status === 'cancelled') {
                $cancelled++;
            }
            if ($status === 'written_off') {
                $writtenOff++;
            }

            if ($order['scheduled_at'] instanceof DateTimeImmutable) {
                $preorder++;
            } else {
                $asap++;
            }

            if ((string) $order['delivery_type'] === 'pickup') {
                $pickup++;
            } else {
                $courier++;
            }

            $marks = is_array($order['phase_marks'] ?? null) ? $order['phase_marks'] : [];
            $createdAt = $order['created_at'];
            $confirmedAt = $this->parseMark($marks, 'confirmed') ?? $order['released_at'];
            $preparingAt = $this->parseMark($marks, 'preparing');
            $readyAt = $this->parseMark($marks, 'ready');
            $deliveredAt = $this->parseMark($marks, 'delivered');

            if ($confirmedAt !== null) {
                $confirmSum += max(0, $confirmedAt->getTimestamp() - $createdAt->getTimestamp());
                $confirmN++;
            }

            if ($deliveredAt !== null) {
                $cycleSum += max(0, $deliveredAt->getTimestamp() - $createdAt->getTimestamp());
                $cycleN++;

                $release = $order['released_at'] ?? $confirmedAt;
                if ($release !== null && $orderBudgetSeconds > 0) {
                    if ($deliveredAt->getTimestamp() - $release->getTimestamp() > $orderBudgetSeconds) {
                        $fulfillmentOver++;
                    }
                }
            }

            if ($preparingAt !== null && $readyAt !== null) {
                $cookSeconds = max(0, $readyAt->getTimestamp() - $preparingAt->getTimestamp());
                $cookSum += $cookSeconds;
                $cookN++;
                if ($cookBudgetSeconds > 0 && $cookSeconds > $cookBudgetSeconds) {
                    $cookOver++;
                }
            }
        }

        return [
            'volume' => [
                'orders_count' => $ordersCount,
            ],
            'money' => [
                'gmv_kopecks' => $gmv,
                'average_check_kopecks' => $ordersCount > 0
                    ? (int) round($gmv / $ordersCount)
                    : null,
                'delivery_fee_kopecks' => $deliveryFees,
            ],
            'outcomes' => [
                'cancelled_count' => $cancelled,
                'written_off_count' => $writtenOff,
                'cancelled_rate' => $this->rate($cancelled, $ordersCount),
                'written_off_rate' => $this->rate($writtenOff, $ordersCount),
            ],
            'mix' => [
                'asap_count' => $asap,
                'preorder_count' => $preorder,
                'pickup_count' => $pickup,
                'courier_count' => $courier,
            ],
            'sla' => [
                'order_budget_minutes' => $orderBudgetMinutes,
                'cook_budget_minutes' => $cookBudgetMinutes,
                'sample_cycle_count' => $cycleN,
                'average_cycle_minutes' => $this->avgMinutes($cycleSum, $cycleN),
                'sample_confirm_count' => $confirmN,
                'average_confirm_minutes' => $this->avgMinutes($confirmSum, $confirmN),
                'sample_cook_count' => $cookN,
                'average_cook_minutes' => $this->avgMinutes($cookSum, $cookN),
                'fulfillment_over_sla_count' => $fulfillmentOver,
                'cook_over_sla_count' => $cookOver,
            ],
        ];
    }

    /**
     * @param  array<string, string>  $marks
     */
    private function parseMark(array $marks, string $key): ?DateTimeImmutable
    {
        $raw = $marks[$key] ?? null;
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($raw);
        } catch (\Exception) {
            return null;
        }
    }

    private function rate(int $part, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return round($part / $total, 4);
    }

    private function avgMinutes(int $sumSeconds, int $n): ?float
    {
        if ($n <= 0) {
            return null;
        }

        return round(($sumSeconds / $n) / 60, 1);
    }
}
