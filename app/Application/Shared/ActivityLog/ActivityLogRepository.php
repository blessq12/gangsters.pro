<?php

namespace App\Application\Shared\ActivityLog;

/**
 * Shared persist/query ActivityLog. Ни одному BC не принадлежит.
 *
 * @phpstan-type ActivityRow array{
 *     id: int,
 *     subject_type: string,
 *     subject_id: int,
 *     action: string,
 *     occurred_at: string,
 *     actor_type: string|null,
 *     actor_id: int|null,
 *     source: string|null,
 *     correlation_id: string|null,
 *     payload: array<string, mixed>,
 *     created_at: string
 * }
 */
interface ActivityLogRepository
{
    public function append(ActivityEntry $entry): void;

    /**
     * Хроника субъекта (asc по occurred_at).
     *
     * @return list<ActivityRow>
     */
    public function listBySubject(string $subjectType, int $subjectId): array;

    /** Ops purge: явная чистка при hard-delete заказа. */
    public function deleteBySubject(string $subjectType, int $subjectId): void;
}
