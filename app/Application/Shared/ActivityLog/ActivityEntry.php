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

    /** @deprecated используй ролевые ACTOR_* */
    public const ACTOR_EMPLOYEE = 'employee';

    public const ACTOR_SYSTEM = 'system';

    public const ACTOR_CLIENT = 'client';

    public const ACTOR_ADMINISTRATOR = 'administrator';

    public const ACTOR_OWNER = 'owner';

    public const ACTOR_KITCHEN = 'kitchen';

    public const ACTOR_COURIER = 'courier';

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

    public static function actorLabel(string $actorType): string
    {
        return match ($actorType) {
            self::ACTOR_CLIENT => 'клиент',
            self::ACTOR_ADMINISTRATOR, self::ACTOR_EMPLOYEE => 'администратор',
            self::ACTOR_OWNER => 'владелец',
            self::ACTOR_KITCHEN => 'кухня',
            self::ACTOR_COURIER => 'курьер',
            self::ACTOR_SYSTEM => 'система',
            default => 'система',
        };
    }
}
