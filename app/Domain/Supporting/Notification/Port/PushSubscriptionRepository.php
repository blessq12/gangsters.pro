<?php

namespace App\Domain\Supporting\Notification\Port;

/**
 * Подписки сотрудников на Web Push.
 */
interface PushSubscriptionRepository
{
    /**
     * @return array{id: int, endpoint: string}
     */
    public function upsert(
        int $employeeId,
        string $endpoint,
        string $p256dh,
        string $auth,
        string $contentEncoding,
        ?string $userAgent,
    ): array;

    public function deleteByEmployeeAndEndpoint(int $employeeId, string $endpoint): void;
}
