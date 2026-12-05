<?php

namespace App\Infrastructure\Broadcasting;

use DateTimeImmutable;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * Контракт ops-уведомления для Reverb → Echo.
 * Ровно одна аудитория → ровно один private-канал.
 */
final readonly class OpsNotificationMessage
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
     * @return list<PrivateChannel>
     */
    public function broadcastChannels(): array
    {
        $branchId = $this->branchId;
        if ($branchId < 1) {
            return [];
        }

        return match ($this->audience) {
            'administrator' => [new PrivateChannel("branch.{$branchId}.ops")],
            'kitchen' => [new PrivateChannel("branch.{$branchId}.kitchen")],
            'courier' => [new PrivateChannel("branch.{$branchId}.delivery")],
            'notes' => [new PrivateChannel("branch.{$branchId}.notes")],
            default => [],
        };
    }

    /**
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
}
