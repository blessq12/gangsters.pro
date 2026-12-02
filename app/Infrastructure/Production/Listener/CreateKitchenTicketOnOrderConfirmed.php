<?php

namespace App\Infrastructure\Production\Listener;

use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Order подтверждён → KitchenTicket (OFF/PARALLEL). INSTEAD — skip.
 */
final class CreateKitchenTicketOnOrderConfirmed
{
    public function __construct(
        private readonly KitchenTicketRepository $tickets,
        private readonly KitchenToBeFlag $flag,
    ) {}

    public function handle(OrderConfirmed $event): void
    {
        if (! $this->flag->runsTicketFlow()) {
            return;
        }

        $existing = $this->tickets->findByOrderId($event->orderId);
        if ($existing !== null) {
            // Активный или отменённый тикет на order_id уже есть (unique) — не дублируем.
            return;
        }

        $lines = $this->mapLines($event->productionLines);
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

    /**
     * @param  list<array{product_id: int, name: string, quantity: int}>  $snapshots
     * @return list<KitchenTicketLine>
     */
    private function mapLines(array $snapshots): array
    {
        $lines = [];
        foreach ($snapshots as $snapshot) {
            $lines[] = KitchenTicketLine::snapshot(
                productId: (int) $snapshot['product_id'],
                name: (string) $snapshot['name'],
                quantity: (int) $snapshot['quantity'],
            );
        }

        return $lines;
    }
}
