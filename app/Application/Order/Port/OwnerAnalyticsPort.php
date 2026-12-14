<?php

namespace App\Application\Order\Port;

use DateTimeImmutable;

/**
 * Read-порт фактов заказов для owner-аналитики (без ActivityLog).
 */
interface OwnerAnalyticsPort
{
    /**
     * @return list<array{
     *     status: string,
     *     delivery_type: string,
     *     scheduled_at: DateTimeImmutable|null,
     *     total_kopecks: int,
     *     delivery_fee_kopecks: int,
     *     created_at: DateTimeImmutable,
     *     released_at: DateTimeImmutable|null,
     *     phase_marks: array<string, string>|null
     * }>
     */
    public function listOrderFacts(
        DateTimeImmutable $createdFrom,
        DateTimeImmutable $createdTo,
        ?int $branchId = null,
    ): array;
}
