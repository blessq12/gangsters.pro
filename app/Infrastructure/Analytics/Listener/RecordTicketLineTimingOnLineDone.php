<?php

namespace App\Infrastructure\Analytics\Listener;

use App\Domain\Core\Production\Event\KitchenTicketLineDone;
use App\Domain\Supporting\Analytics\Enum\TicketLineTimingPhase;
use App\Domain\Supporting\Analytics\Repository\TicketLineTimingFactRepository;

final class RecordTicketLineTimingOnLineDone
{
    public function __construct(
        private readonly TicketLineTimingFactRepository $timings,
    ) {}

    public function handle(KitchenTicketLineDone $event): void
    {
        $this->timings->record(
            orderId: $event->orderId,
            ticketId: $event->ticketId,
            lineId: $event->lineId,
            phase: TicketLineTimingPhase::Done->value,
            occurredAt: $event->doneAt,
            employeeId: $event->employeeId,
        );
    }
}
