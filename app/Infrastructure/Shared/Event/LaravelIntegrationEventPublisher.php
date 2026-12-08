<?php

namespace App\Infrastructure\Shared\Event;

use App\Application\Shared\IntegrationEventPublisher;

final class LaravelIntegrationEventPublisher implements IntegrationEventPublisher
{
    public function publish(object $event): void
    {
        event($event);
    }
}
