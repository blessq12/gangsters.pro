<?php

namespace App\Application\Notification\Command;

use App\Domain\Supporting\Notification\Port\PushSubscriptionRepository;

final class SubscribePushUseCase
{
    public function __construct(
        private readonly PushSubscriptionRepository $subscriptions,
    ) {}

    /**
     * @return array{id: int, endpoint: string}
     */
    public function execute(
        int $employeeId,
        string $endpoint,
        string $p256dh,
        string $auth,
        string $contentEncoding = 'aesgcm',
        ?string $userAgent = null,
    ): array {
        return $this->subscriptions->upsert(
            $employeeId,
            $endpoint,
            $p256dh,
            $auth,
            $contentEncoding,
            $userAgent,
        );
    }
}
