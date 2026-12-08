<?php

namespace App\Domain\Core\Order\Event;

use DateTimeImmutable;

/**
 * К заказу добавлен комментарий (ORD_order_notes).
 *
 * @phpstan-type NoteDto array{
 *     id: int,
 *     body: string,
 *     author_employee_id: int|null,
 *     author_name: string|null,
 *     author_role: string|null,
 *     source: string,
 *     created_at: string
 * }
 */
final readonly class OrderNoteAdded
{
    /**
     * @param  NoteDto  $note
     */
    public function __construct(
        public int $orderId,
        public int $branchId,
        public array $note,
        public ?int $actorEmployeeId,
        public DateTimeImmutable $occurredAt = new DateTimeImmutable,
    ) {}
}
