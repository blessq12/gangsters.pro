<?php

namespace App\Application\Client\Command;

use App\Domain\Supporting\Client\Port\ClientPushSubscriptionRepository;

final class SubscribeClientPushUseCase
{
    public function __construct(
        private readonly ClientPushSubscriptionRepository $subscriptions,
    ) {}

    /**
     * @return array{id: int, endpoint: string}
     */
    public function execute(
        int $clientId,
        string $endpoint,
        string $p256dh,
        string $auth,
        string $contentEncoding = 'aesgcm',
        ?string $userAgent = null,
    ): array {
        return $this->subscriptions->upsert(
            $clientId,
            $endpoint,
            $p256dh,
            $auth,
            $contentEncoding,
            $userAgent,
        );
    }
}
