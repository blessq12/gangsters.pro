<?php

namespace App\Domain\Supporting\Analytics\Repository;

use DateTimeImmutable;

interface OrderTransitionFactRepository
{
    public function record(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        DateTimeImmutable $occurredAt,
        ?int $actorEmployeeId = null,
        ?string $source = null,
    ): void;

    /**
     * @param  list<int>  $orderIds
     * @return array<int, DateTimeImmutable> map orderId → occurred_at of transition to `confirmed`
     */
    public function findReleasedAtByOrderIds(array $orderIds): array;

    /**
     * Выпуски (to_status=confirmed) за период.
     *
     * @return list<array{order_id: int, released_at: DateTimeImmutable}>
     */
    public function listReleasesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Первые переходы в status для набора заказов.
     *
     * @param  list<int>  $orderIds
     * @return array<int, DateTimeImmutable>
     */
    public function findFirstToStatusByOrderIds(array $orderIds, string $toStatus): array;
}
