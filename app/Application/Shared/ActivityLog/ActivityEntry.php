<?php

namespace App\Application\Shared\ActivityLog;

use DateTimeImmutable;

/**
 * Запись Shared ActivityLog (append-only).
 *
 * @phpstan-type ActivityPayload array{
 *     summary: string,
 *     before?: mixed,
 *     after?: mixed,
 *     changes?: list<array{field: string, old: mixed, new: mixed}>,
 *     consequences?: array<string, mixed>,
 *     meta?: array<string, mixed>
 * }
 */
final readonly class ActivityEntry
{
    public const SUBJECT_ORDER = 'order';

    public const ACTOR_EMPLOYEE = 'employee';

    public const ACTOR_SYSTEM = 'system';

    public const ACTOR_CLIENT = 'client';

    /**
     * @param  ActivityPayload  $payload
     */
    public function __construct(
        public string $subjectType,
        public int $subjectId,
        public string $action,
        public DateTimeImmutable $occurredAt,
        public array $payload,
        public ?string $actorType = null,
        public ?int $actorId = null,
        public ?string $source = null,
        public ?string $correlationId = null,
    ) {}
}
