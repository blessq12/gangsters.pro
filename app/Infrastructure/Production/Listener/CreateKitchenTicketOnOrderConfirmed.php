<?php

namespace App\Infrastructure\Production\Listener;

use App\Application\Production\Port\KitchenTicketProductionLinesExpanderPort;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;

/**
 * Order подтверждён → KitchenTicket (кухня + pack-only комплектные).
 */
final class CreateKitchenTicketOnOrderConfirmed
{
    public function __construct(
        private readonly KitchenTicketRepository $tickets,
        private readonly KitchenTicketProductionLinesExpanderPort $expander,
    ) {}

    public function handle(OrderConfirmed $event): void
    {
        $existing = $this->tickets->findByOrderId($event->orderId);
        if ($existing !== null) {
            // Активный или отменённый тикет на order_id уже есть (unique) — не дублируем.
            return;
        }

        $lines = [
            ...$this->expander->expand($event->branchId, $event->productionLines),
            ...$this->expander->packOnlyComplements($event->packingComplements),
        ];
        if ($lines === []) {
            return;
        }

        $ticket = KitchenTicket::queue(
            orderId: $event->orderId,
            branchId: $event->branchId,
            lines: $lines,
        );
        $this->tickets->enqueue($ticket);
    }
}
