<?php

namespace App\Application\Order\Sla;

use App\Domain\Core\Order\Enum\OrderStatus;
use DateTimeImmutable;

/**
 * Live remaining/overdue из штампов Order + config/sla.php (без Analytics BC).
 */
final class ComputeOrderSla
{
    public function __construct(
        private readonly int $orderFulfillmentMinutes,
        private readonly int $ticketCookMinutes,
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
    public function compute(
        OrderStatus $status,
        ?DateTimeImmutable $scheduledAt,
        ?DateTimeImmutable $releasedAt,
        ?DateTimeImmutable $now = null,
    ): array {
        $now ??= new DateTimeImmutable;

        if ($this->isTerminal($status)) {
            return $this->emptyPayload();
        }

        if ($status === OrderStatus::ConfirmedPreorder) {
            return $this->forConfirmedPreorder($scheduledAt, $now);
        }

        if (! $this->countsAfterRelease($status)) {
            return $this->emptyPayload();
        }

        if ($releasedAt === null) {
            return $this->emptyPayload();
        }

        return $this->forReleased($releasedAt, $now);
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

    /**
     * @return array{
     *   released_at: ?string,
     *   order_remaining_seconds: ?int,
     *   order_overdue: bool,
     *   ticket_remaining_seconds: ?int,
     *   ticket_overdue: bool
     * }
     */
    private function forConfirmedPreorder(?DateTimeImmutable $scheduledAt, DateTimeImmutable $now): array
    {
        if ($scheduledAt === null) {
            return $this->emptyPayload();
        }

        $orderRemaining = $this->secondsUntil(
            $scheduledAt->modify(sprintf('-%d minutes', $this->orderFulfillmentMinutes)),
            $now,
        );

        return [
            'released_at' => null,
            'order_remaining_seconds' => $orderRemaining,
            'order_overdue' => $orderRemaining < 0,
            'ticket_remaining_seconds' => null,
            'ticket_overdue' => false,
        ];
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
    private function forReleased(DateTimeImmutable $releasedAt, DateTimeImmutable $now): array
    {
        $orderDeadline = $releasedAt->modify(sprintf('+%d minutes', $this->orderFulfillmentMinutes));
        $ticketDeadline = $releasedAt->modify(sprintf('+%d minutes', $this->ticketCookMinutes));

        $orderRemaining = $this->secondsUntil($orderDeadline, $now);
        $ticketRemaining = $this->secondsUntil($ticketDeadline, $now);

        return [
            'released_at' => $releasedAt->format(DATE_ATOM),
            'order_remaining_seconds' => $orderRemaining,
            'order_overdue' => $orderRemaining < 0,
            'ticket_remaining_seconds' => $ticketRemaining,
            'ticket_overdue' => $ticketRemaining < 0,
        ];
    }

    private function secondsUntil(DateTimeImmutable $deadline, DateTimeImmutable $now): int
    {
        return $deadline->getTimestamp() - $now->getTimestamp();
    }

    private function isTerminal(OrderStatus $status): bool
    {
        return in_array($status, [
            OrderStatus::Cancelled,
            OrderStatus::Delivered,
            OrderStatus::WrittenOff,
        ], true);
    }

    private function countsAfterRelease(OrderStatus $status): bool
    {
        return in_array($status, [
            OrderStatus::Confirmed,
            OrderStatus::Preparing,
            OrderStatus::Ready,
            OrderStatus::Packed,
            OrderStatus::AssignedToRoute,
            OrderStatus::InTransit,
        ], true);
    }
}
