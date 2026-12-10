<?php

namespace App\Infrastructure\Analytics\Listener;

use App\Domain\Core\Production\Event\KitchenTicketLineDone;
use App\Domain\Supporting\Analytics\Enum\TicketLineTimingPhase;
use App\Domain\Supporting\Analytics\Repository\TicketLineTimingFactRepository;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RecordTicketLineTimingOnLineDone
{
    public function __construct(
        private readonly TicketLineTimingFactRepository $timings,
    ) {}

    public function handle(KitchenTicketLineDone $event): void
    {
        try {
            $this->timings->record(
                orderId: $event->orderId,
                ticketId: $event->ticketId,
                lineId: $event->lineId,
                phase: TicketLineTimingPhase::Done->value,
                occurredAt: $event->doneAt,
                employeeId: $event->employeeId,
            );
        } catch (Throwable $e) {
            Log::error('analytics.ticket_line_timing_fact_failed', [
                'order_id' => $event->orderId,
                'ticket_id' => $event->ticketId,
                'line_id' => $event->lineId,
                'phase' => TicketLineTimingPhase::Done->value,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
