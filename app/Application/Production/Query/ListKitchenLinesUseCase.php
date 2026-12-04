<?php

namespace App\Application\Production\Query;

use App\Application\Shared\PageParams;
use App\Domain\Core\Production\Enum\KitchenTicketLineStatus;
use App\Domain\Core\Production\Port\ProductionOrderSnapshotPort;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;

/**
 * Очередь линий филиала по is_hot (горячее / холодное).
 */
final class ListKitchenLinesUseCase
{
    public function __construct(
        private readonly KitchenTicketRepository $tickets,
        private readonly ProductionOrderSnapshotPort $orders,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int, offset: int, limit: int}
     */
    public function execute(
        int $branchId,
        bool $isHot,
        int $offset = 0,
        int $limit = PageParams::DEFAULT_LIMIT,
    ): array {
        ['offset' => $offset, 'limit' => $limit] = PageParams::normalize($offset, $limit);

        $tickets = $this->tickets->listActiveByBranch($branchId);
        $orderIds = [];
        foreach ($tickets as $ticket) {
            $orderIds[] = $ticket->orderId();
        }
        $snapshots = $this->orders->findMany(array_values(array_unique($orderIds)));

        $items = [];
        foreach ($tickets as $ticket) {
            $order = $snapshots[$ticket->orderId()] ?? null;
            foreach ($ticket->lines() as $line) {
                if ($line->isHot() !== $isHot) {
                    continue;
                }
                $status = $line->status();
                if ($status !== KitchenTicketLineStatus::Queued
                    && $status !== KitchenTicketLineStatus::InProgress) {
                    continue;
                }
                if (! $line->hasId()) {
                    continue;
                }

                $items[] = [
                    'id' => $line->id(),
                    'order_id' => $ticket->orderId(),
                    'order_number' => $order['number'] ?? null,
                    'ticket_id' => $ticket->hasId() ? $ticket->id() : null,
                    'ticket_status' => $ticket->status()->value,
                    'name' => $line->name(),
                    'quantity' => $line->quantity(),
                    'is_hot' => $line->isHot(),
                    'set_id' => $line->setId(),
                    'set_name' => $line->setName(),
                    'set_ref' => $line->setRef(),
                    'status' => $status->value,
                    'in_progress_by' => $line->inProgressBy(),
                    'in_progress_at' => $line->inProgressAt()?->format(DATE_ATOM),
                ];
            }
        }

        $total = count($items);
        $page = array_slice($items, $offset, $limit);

        return PageParams::wrap($page, $total, $offset, $limit);
    }
}
