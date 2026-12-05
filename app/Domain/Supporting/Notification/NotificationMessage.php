<?php

namespace App\Domain\Supporting\Notification;

use DateTimeImmutable;

/**
 * Контракт staff-notify (realtime + push). Без Eloquent/Reverb.
 * Ровно одна аудитория на сообщение.
 */
final readonly class NotificationMessage
{
    /**
     * @param  'orders'|'packing'|'kitchen'|'delivery'|'system'  $context
     * @param  'administrator'|'kitchen'|'courier'|'notes'  $audience
     * @param  'success'|'error'|'info'  $severity
     * @param  array<string, mixed>|null  $data
     */
    public function __construct(
        public string $id,
        public string $context,
        public string $type,
        public string $severity,
        public string $title,
        public string $message,
        public int $branchId,
        public string $audience,
        public bool $silent = false,
        public ?int $orderId = null,
        public ?int $ticketId = null,
        public ?int $routeSheetId = null,
        public ?int $actorEmployeeId = null,
        public ?int $recipientEmployeeId = null,
        public DateTimeImmutable $occurredAt = new DateTimeImmutable,
        public ?array $data = null,
    ) {}

    /**
     * Wire-contract для Echo / Web Push (поля 1:1 со старым toPayload).
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'context' => $this->context,
            'type' => $this->type,
            'severity' => $this->severity,
            'title' => $this->title,
            'message' => $this->message,
            'branch_id' => $this->branchId,
            'audience' => $this->audience,
            'silent' => $this->silent,
            'order_id' => $this->orderId,
            'ticket_id' => $this->ticketId,
            'route_sheet_id' => $this->routeSheetId,
            'actor_employee_id' => $this->actorEmployeeId,
            'recipient_employee_id' => $this->recipientEmployeeId,
            'occurred_at' => $this->occurredAt->format(DATE_ATOM),
            'data' => $this->data,
        ];
    }

    /**
     * Kind private-канала branch.{id}.{kind} без Laravel.
     *
     * @return 'ops'|'kitchen'|'delivery'|'notes'|null
     */
    public function realtimeChannelKind(): ?string
    {
        return match ($this->audience) {
            'administrator' => 'ops',
            'kitchen' => 'kitchen',
            'courier' => 'delivery',
            'notes' => 'notes',
            default => null,
        };
    }
}
