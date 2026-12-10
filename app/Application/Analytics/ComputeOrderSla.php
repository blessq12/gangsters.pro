<?php

namespace App\Application\Analytics;

use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use DateTimeImmutable;

final class ComputeOrderSla
{
    public function __construct(
        private readonly OrderTransitionFactRepository $transitions,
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
        int $orderId,
        OrderStatus $status,
        ?DateTimeImmutable $scheduledAt,
        ?DateTimeImmutable $now = null,
        ?DateTimeImmutable $releasedAt = null,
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

        $releasedAt ??= $this->transitions->findReleasedAtByOrderIds([$orderId])[$orderId] ?? null;
        if ($releasedAt === null) {
            return $this->emptyPayload();
        }

        return $this->forReleased($releasedAt, $now);
    }

    /**
     * @param  list<int>  $orderIds
     * @return array<int, DateTimeImmutable>
     */
    public function preloadReleasedAt(array $orderIds): array
    {
        return $this->transitions->findReleasedAtByOrderIds($orderIds);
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

    /**
     * @return array{
     *   released_at: ?string,
     *   order_remaining_seconds: ?int,
     *   order_overdue: bool,
     *   ticket_remaining_seconds: ?int,
     *   ticket_overdue: bool
     * }
     */
    private function emptyPayload(): array
    {
        return [
            'released_at' => null,
            'order_remaining_seconds' => null,
            'order_overdue' => false,
            'ticket_remaining_seconds' => null,
            'ticket_overdue' => false,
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