<?php

namespace App\Infrastructure\Analytics\Listener;

use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Domain\Supporting\Analytics\Enum\TicketLineTimingPhase;
use App\Domain\Supporting\Analytics\Repository\TicketLineTimingFactRepository;

final class RecordTicketLineTimingOnLinePacked
{
    public function __construct(
        private readonly TicketLineTimingFactRepository $timings,
    ) {}

    public function handle(KitchenTicketLinePacked $event): void
    {
        $this->timings->record(
            orderId: $event->orderId,
            ticketId: $event->ticketId,
            lineId: $event->lineId,
            phase: TicketLineTimingPhase::Packed->value,
            occurredAt: $event->packedAt,
            employeeId: $event->employeeId,
        );
    }
}
