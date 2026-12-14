<?php

namespace App\Infrastructure\Shared\ActivityLog\Listener;

use App\Application\Shared\ActivityLog\ActivityLogRecorder;
use App\Application\Shared\ActivityLog\DomainEventToActivityMapper;

/**
 * Observer: domain event → Shared ActivityLog (sync, как notify).
 */
final class RecordActivityOnDomainEvent
{
    public function __construct(
        private readonly DomainEventToActivityMapper $mapper,
        private readonly ActivityLogRecorder $recorder,
    ) {}

    public function handle(object $event): void
    {
        foreach ($this->mapper->mapMany($event) as $entry) {
            $this->recorder->record($entry);
        }
    }
}
