<?php

namespace App\Infrastructure\Production\Listener;

use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;
use App\Infrastructure\Production\Support\KitchenToBeFlag;

/**
 * Order отмена → cancel KitchenTicket (OFF/PARALLEL). INSTEAD — skip.
 */
final class CancelKitchenTicketOnOrderCancelled
{
    public function __construct(
        private readonly KitchenTicketRepository $tickets,
        private readonly KitchenToBeFlag $flag,
    ) {}

    public function handle(OrderCancelled $event): void
    {
        if (! $this->flag->runsTicketFlow()) {
            return;
        }

        $ticket = $this->tickets->findByOrderId($event->orderId);
        if ($ticket === null) {
            return;
        }

        try {
            $ticket->cancel();
        } catch (\LogicException) {
            return;
        }

        $this->tickets->save($ticket);

        foreach ($ticket->pullDomainEvents() as $domainEvent) {
            event($domainEvent);
        }
    }
}
