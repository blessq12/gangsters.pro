<?php

namespace App\Infrastructure\Analytics\Repository;

use App\Domain\Supporting\Analytics\Repository\TicketLineTimingFactRepository;
use App\Infrastructure\Analytics\Model\TicketLineTimingFactModel;
use DateTimeImmutable;

final class EloquentTicketLineTimingFactRepository implements TicketLineTimingFactRepository
{
    public function record(
        int $orderId,
        int $ticketId,
        int $lineId,
        string $phase,
        DateTimeImmutable $occurredAt,
        ?int $employeeId = null,
    ): void {
        TicketLineTimingFactModel::query()->insertOrIgnore([
            'order_id' => $orderId,
            'ticket_id' => $ticketId,
            'line_id' => $lineId,
            'phase' => $phase,
            'occurred_at' => $this->normalizeTimestamp($occurredAt),
            'employee_id' => $employeeId !== null && $employeeId > 0 ? $employeeId : null,
        ]);
    }

    private function normalizeTimestamp(DateTimeImmutable $occurredAt): string
    {
        return $occurredAt->format('Y-m-d H:i:s');
    }
}
