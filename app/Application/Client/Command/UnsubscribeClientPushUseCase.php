<?php

namespace App\Application\Client\Command;

use App\Domain\Supporting\Client\Port\ClientPushSubscriptionRepository;

final class UnsubscribeClientPushUseCase
{
    public function __construct(
        private readonly ClientPushSubscriptionRepository $subscriptions,
    ) {}

    public function execute(int $clientId, string $endpoint): void
    {
        $this->subscriptions->deleteByClientAndEndpoint($clientId, $endpoint);
    }
}
