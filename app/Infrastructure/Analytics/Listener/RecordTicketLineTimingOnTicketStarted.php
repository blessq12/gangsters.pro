<?php

namespace App\Infrastructure\Analytics\Listener;

use App\Domain\Core\Production\Event\KitchenTicketStarted;
use App\Domain\Supporting\Analytics\Enum\TicketLineTimingPhase;
use App\Domain\Supporting\Analytics\Repository\TicketLineTimingFactRepository;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Старт тикета целиком (line_id = 0) — метка начала работы по заказу на кухне.
 */
final class RecordTicketLineTimingOnTicketStarted
{
    private const TICKET_LEVEL_LINE_ID = 0;

    public function __construct(
        private readonly TicketLineTimingFactRepository $timings,
    ) {}

    public function handle(KitchenTicketStarted $event): void
    {
        try {
            $this->timings->record(
                orderId: $event->orderId,
                ticketId: $event->ticketId,
                lineId: self::TICKET_LEVEL_LINE_ID,
                phase: TicketLineTimingPhase::StartWork->value,
                occurredAt: $event->startedAt,
                employeeId: $event->employeeId,
            );
        } catch (Throwable $e) {
            Log::error('analytics.ticket_line_timing_fact_failed', [
                'order_id' => $event->orderId,
                'ticket_id' => $event->ticketId,
                'line_id' => self::TICKET_LEVEL_LINE_ID,
                'phase' => TicketLineTimingPhase::StartWork->value,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
