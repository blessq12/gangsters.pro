<?php

namespace App\Application\Order\Sla;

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
    public function forOrder(Order $order, ?DateTimeImmutable $now = null): array
    {
        return $this->forOrderContext(
            status: $order->status(),
            scheduledAt: $order->scheduledAt(),
            releasedAt: $order->releasedAt(),
            now: $now,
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
        OrderStatus|string $status,
        ?DateTimeImmutable $scheduledAt = null,
        ?DateTimeImmutable $releasedAt = null,
        ?DateTimeImmutable $now = null,
    ): array {
        if (is_string($status) && trim($status) === '') {
            return $this->emptyPayload();
        }

        $statusEnum = $status instanceof OrderStatus
            ? $status
            : OrderStatus::from($status);

        return $this->computeOrderSla->compute(
            status: $statusEnum,
            scheduledAt: $scheduledAt,
            releasedAt: $releasedAt,
            now: $now,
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
    public function emptyPayload(): array
    {
        return $this->computeOrderSla->emptyPayload();
    }
}
