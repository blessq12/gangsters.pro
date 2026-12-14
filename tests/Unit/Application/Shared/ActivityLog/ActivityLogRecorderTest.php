<?php

namespace Tests\Unit\Application\Shared\ActivityLog;

use App\Application\Shared\ActivityLog\ActivityEntry;
use App\Application\Shared\ActivityLog\ActivityLogRecorder;
use App\Application\Shared\ActivityLog\ActivityLogRepository;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ActivityLogRecorderTest extends TestCase
{
    public function test_record_delegates_to_repository(): void
    {
        $repo = new class implements ActivityLogRepository
        {
            public ?ActivityEntry $last = null;

            public function append(ActivityEntry $entry): void
            {
                $this->last = $entry;
            }

            public function listBySubject(string $subjectType, int $subjectId): array
            {
                return [];
            }

            public function deleteBySubject(string $subjectType, int $subjectId): void {}
        };

        $recorder = new ActivityLogRecorder($repo);
        $entry = new ActivityEntry(
            subjectType: ActivityEntry::SUBJECT_ORDER,
            subjectId: 1,
            action: 'order.placed',
            occurredAt: new DateTimeImmutable,
            payload: ['summary' => 'ok'],
        );
        $recorder->record($entry);

        $this->assertSame($entry, $repo->last);
    }

    public function test_record_rejects_empty_summary(): void
    {
        $repo = new class implements ActivityLogRepository
        {
            public function append(ActivityEntry $entry): void {}

            public function listBySubject(string $subjectType, int $subjectId): array
            {
                return [];
            }

            public function deleteBySubject(string $subjectType, int $subjectId): void {}
        };

        $recorder = new ActivityLogRecorder($repo);

        $this->expectException(\InvalidArgumentException::class);
        $recorder->record(new ActivityEntry(
            subjectType: ActivityEntry::SUBJECT_ORDER,
            subjectId: 1,
            action: 'order.placed',
            occurredAt: new DateTimeImmutable,
            payload: [],
        ));
    }
}
