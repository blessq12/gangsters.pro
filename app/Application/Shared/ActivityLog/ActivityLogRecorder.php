<?php

namespace App\Application\Shared\ActivityLog;

/**
 * Facade append-only записи ActivityLog.
 */
final class ActivityLogRecorder
{
    public function __construct(
        private readonly ActivityLogRepository $repository,
    ) {}

    public function record(ActivityEntry $entry): void
    {
        if ($entry->subjectType === '' || $entry->subjectId < 1) {
            throw new \InvalidArgumentException('ActivityLog: некорректный субъект.');
        }

        if ($entry->action === '') {
            throw new \InvalidArgumentException('ActivityLog: пустой action.');
        }

        if (! isset($entry->payload['summary']) || ! is_string($entry->payload['summary'])) {
            throw new \InvalidArgumentException('ActivityLog: payload.summary обязателен.');
        }

        $this->repository->append($entry);
    }
}
