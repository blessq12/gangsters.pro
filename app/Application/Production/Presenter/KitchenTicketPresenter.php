<?php

namespace App\Application\Production\Presenter;

use App\Application\Order\Sla\SlaPresenter;
use App\Domain\Core\Production\Entity\KitchenTicket;
use DateTimeImmutable;

final class KitchenTicketPresenter
{
    public function __construct(
        private readonly SlaPresenter $slaPresenter,
    ) {}

    /**
     * @param  array{
     *     id: int,
     *     number: string|null,
     *     branch_id: int|null,
     *     status: string,
     *     comment: string|null,
     *     lines: list<array{product_id: int, name: string, quantity: int, line_type: string}>,
     *     scheduled_at?: string|null,
     *     released_at?: string|null
     * }|null  $order
     * @return array<string, mixed>
     */
    public function present(KitchenTicket $ticket, ?array $order = null): array
    {
        $ticketLines = [];
        foreach ($ticket->lines() as $line) {
            $ticketLines[] = [
                'id' => $line->hasId() ? $line->id() : null,
                'product_id' => $line->productId(),
                'name' => $line->name(),
                'quantity' => $line->quantity(),
                'is_hot' => $line->isHot(),
                'pack_only' => $line->isPackOnly(),
                'set_id' => $line->setId(),
                'set_name' => $line->setName(),
                'set_ref' => $line->setRef(),
                'size_code' => $line->sizeCode(),
                'size_label' => $line->sizeLabel(),
                'status' => $line->status()->value,
                'in_progress_by' => $line->inProgressBy(),
                'in_progress_at' => $line->inProgressAt()?->format(DATE_ATOM),
                'done_by' => $line->doneBy(),
                'done_at' => $line->doneAt()?->format(DATE_ATOM),
                'packed_by' => $line->packedBy(),
                'packed_at' => $line->packedAt()?->format(DATE_ATOM),
            ];
        }

        $sla = $this->slaPresenter->emptyPayload();
        if ($order !== null && isset($order['status']) && is_string($order['status']) && $order['status'] !== '') {
            $sla = $this->slaPresenter->forOrderContext(
                status: $order['status'],
                scheduledAt: $this->parseOptionalTimestamp($order['scheduled_at'] ?? null),
                releasedAt: $this->parseOptionalTimestamp($order['released_at'] ?? null),
            );
        }

        return [
            'id' => $ticket->hasId() ? $ticket->id() : null,
            'order_id' => $ticket->orderId(),
            'order_number' => $order['number'] ?? null,
            'branch_id' => $ticket->branchId(),
            'assignee_employee_id' => $ticket->assigneeEmployeeId(),
            'status' => $ticket->status()->value,
            'lines' => $ticketLines,
            'started_at' => $ticket->startedAt()?->format(DATE_ATOM),
            'completed_at' => $ticket->completedAt()?->format(DATE_ATOM),
            'sla' => $sla,
            'order' => $order,
        ];
    }

    private function parseOptionalTimestamp(mixed $raw): ?DateTimeImmutable
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return new DateTimeImmutable($raw);
    }
}
