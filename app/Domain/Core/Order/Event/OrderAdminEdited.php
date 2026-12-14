<?php

namespace App\Domain\Core\Order\Event;

use DateTimeImmutable;

/**
 * Админская правка полей заказа (field-diff для ActivityLog).
 *
 * @phpstan-type ChangeRow array{field: string, old: mixed, new: mixed}
 */
final readonly class OrderAdminEdited
{
    /**
     * @param  list<ChangeRow>  $changes
     */
    public function __construct(
        public int $orderId,
        public array $changes,
        public ?int $actorEmployeeId = null,
        public DateTimeImmutable $occurredAt = new DateTimeImmutable,
    ) {}
}
