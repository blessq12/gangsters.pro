<?php

namespace App\Application\Notification\Command;

use App\Domain\Supporting\Notification\Port\PushSubscriptionRepository;

final class UnsubscribePushUseCase
{
    public function __construct(
        private readonly PushSubscriptionRepository $subscriptions,
    ) {}

    public function execute(int $employeeId, string $endpoint): void
    {
        $this->subscriptions->deleteByEmployeeAndEndpoint($employeeId, $endpoint);
    }
}
