<?php

namespace App\Domain\Supporting\Analytics\Repository;

use DateTimeImmutable;

interface TicketLineTimingFactRepository
{
    public function record(
        int $orderId,
        int $ticketId,
        int $lineId,
        string $phase,
        DateTimeImmutable $occurredAt,
        ?int $employeeId = null,
    ): void;
}
