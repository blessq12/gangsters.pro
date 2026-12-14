<?php

namespace App\Application\Order\Port;

use DateTimeImmutable;

/**
 * DB-maintenance порт: выборка и физический снос dead legacy ORD_orders.
 */
interface DeadLegacyOrderPurgePort
{
    /**
     * Кандидаты по SQL-фильтрам S1–S3 (+ опции); без загрузки доменного агрегата.
     *
     * @param  list<string>|null  $statusWhitelist
     * @return list<array{
     *     order_id: int,
     *     status: string,
     *     created_at: DateTimeImmutable,
     *     branch_id: int|null,
     *     has_ticket: bool,
     *     has_route_stop: bool,
     *     has_payment: bool
     * }>
     */
    public function listCandidates(
        DateTimeImmutable $before,
        ?array $statusWhitelist,
        ?int $branchId,
        ?int $limit,
    ): array;

    /**
     * Повторная проверка S1–S3 для TOCTOU перед DELETE.
     *
     * @param  list<string>|null  $statusWhitelist
     */
    public function stillMatches(
        int $orderId,
        DateTimeImmutable $before,
        ?array $statusWhitelist,
        ?int $branchId,
    ): bool;

    /**
     * Физический DELETE ORD_orders (cascade lines/notes).
     * Shared ActivityLog чистится явно в адаптере (ops-исключение).
     */
    public function deleteOrder(int $orderId): void;
}
