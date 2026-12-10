<?php

namespace App\Application\Analytics;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderStatus;
use DateTimeImmutable;

final class SlaPresenter
{
    public function __construct(
        private readonly ComputeOrderSla $computeOrderSla,
    ) {}

    /**
     * @return array{
     *   released_at: ?string,
     *   order_remaining_seconds: ?int,
     *   order_overdue: bool,
     *   ticket_remaining_seconds: ?int,
     *   ticket_overdue: bool
     * }
     */
    public function forOrder(Order $order, ?DateTimeImmutable $releasedAt = null): array
    {
        if (! $order->hasId()) {
            return $this->emptyPayload();
        }

        return $this->forOrderContext(
            orderId: $order->id(),
            status: $order->status(),
            scheduledAt: $order->scheduledAt(),
            releasedAt: $releasedAt,
        );
    }

    /**
     * @return array{
     *   released_at: ?string,
     *   order_remaining_seconds: ?int,
     *   order_overdue: bool,
     *   ticket_remaining_seconds: ?int,
     *   ticket_overdue: bool
     * }
     */
    public function forOrderContext(
        int $orderId,
        OrderStatus|string $status,
        ?DateTimeImmutable $scheduledAt = null,
        ?DateTimeImmutable $releasedAt = null,
        ?DateTimeImmutable $now = null,
    ): array {
        if ($orderId <= 0) {
            return $this->emptyPayload();
        }

        $statusEnum = $status instanceof OrderStatus
            ? $status
            : OrderStatus::from($status);

        return $this->computeOrderSla->compute(
            orderId: $orderId,
            status: $statusEnum,
            scheduledAt: $scheduledAt,
            now: $now,
            releasedAt: $releasedAt,
        );
    }

    /**
     * @param  list<int>  $orderIds
     * @return array<int, DateTimeImmutable>
     */
    public function preloadReleasedAt(array $orderIds): array
    {
        return $this->computeOrderSla->preloadReleasedAt($orderIds);
    }

    /**
     * @return array{
     *   released_at: ?string,
     *   order_remaining_seconds: ?int,
     *   order_overdue: bool,
     *   ticket_remaining_seconds: ?int,
     *   ticket_overdue: bool
     * }
     */
    public function emptyPayload(): array
    {
        return [
            'released_at' => null,
            'order_remaining_seconds' => null,
            'order_overdue' => false,
            'ticket_remaining_seconds' => null,
            'ticket_overdue' => false,
        ];
    }
}