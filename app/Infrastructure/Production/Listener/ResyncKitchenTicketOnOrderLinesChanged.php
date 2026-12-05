<?php

namespace App\Infrastructure\Production\Listener;

use App\Application\Production\Port\KitchenTicketProductionLinesExpanderPort;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Production\Enum\KitchenTicketStatus;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;

/**
 * Order lines changed → resync KitchenTicket (кухня + pack-only комплектные).
 */
final class ResyncKitchenTicketOnOrderLinesChanged
{
    public function __construct(
        private readonly KitchenTicketRepository $tickets,
        private readonly KitchenTicketProductionLinesExpanderPort $expander,
    ) {}

    public function handle(OrderLinesChanged $event): void
    {
        $ticket = $this->tickets->findByOrderId($event->orderId);
        if ($ticket === null || $ticket->status() === KitchenTicketStatus::Cancelled) {
            return;
        }

        $lines = [
            ...$this->expander->expand($ticket->branchId(), $event->productionLines),
            ...$this->expander->packOnlyComplements($event->packingComplements),
        ];
        if ($lines === []) {
            return;
        }

        $ticket->resyncProductionLines($lines);
        $this->tickets->save($ticket);
    }
}
