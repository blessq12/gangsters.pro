<?php

namespace App\Infrastructure\Shared\ActivityLog;

use App\Application\Shared\ActivityLog\ActivityEntry;
use App\Application\Shared\ActivityLog\ActivityLogRepository;
use App\Infrastructure\Shared\ActivityLog\Model\ActivityLogModel;
use DateTimeImmutable;
use Illuminate\Database\QueryException;

final class EloquentActivityLogRepository implements ActivityLogRepository
{
    public function append(ActivityEntry $entry): void
    {
        try {
            ActivityLogModel::query()->create([
                'subject_type' => $entry->subjectType,
                'subject_id' => $entry->subjectId,
                'action' => $entry->action,
                'occurred_at' => $entry->occurredAt,
                'actor_type' => $entry->actorType,
                'actor_id' => $entry->actorId !== null && $entry->actorId > 0
                    ? $entry->actorId
                    : null,
                'source' => $entry->source,
                'correlation_id' => $entry->correlationId,
                'payload' => $entry->payload,
                'created_at' => new DateTimeImmutable,
            ]);
        } catch (QueryException $e) {
            // Идемпотентность по correlation_id (unique).
            if ($entry->correlationId !== null && $this->isUniqueViolation($e)) {
                return;
            }

            throw $e;
        }
    }

    public function listBySubject(string $subjectType, int $subjectId): array
    {
        return ActivityLogModel::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ActivityLogModel $row): array => $this->present($row))
            ->all();
    }

    public function deleteBySubject(string $subjectType, int $subjectId): void
    {
        ActivityLogModel::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->delete();
    }

    /**
     * @return array{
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
    private function present(ActivityLogModel $row): array
    {
        $occurred = $row->occurred_at;
        $created = $row->created_at;

        return [
            'id' => (int) $row->id,
            'subject_type' => (string) $row->subject_type,
            'subject_id' => (int) $row->subject_id,
            'action' => (string) $row->action,
            'occurred_at' => $occurred instanceof \DateTimeInterface
                ? $occurred->format(DATE_ATOM)
                : (new DateTimeImmutable)->format(DATE_ATOM),
            'actor_type' => $row->actor_type !== null ? (string) $row->actor_type : null,
            'actor_id' => $row->actor_id !== null ? (int) $row->actor_id : null,
            'source' => $row->source !== null ? (string) $row->source : null,
            'correlation_id' => $row->correlation_id !== null ? (string) $row->correlation_id : null,
            'payload' => is_array($row->payload) ? $row->payload : [],
            'created_at' => $created instanceof \DateTimeInterface
                ? $created->format(DATE_ATOM)
                : (new DateTimeImmutable)->format(DATE_ATOM),
        ];
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $code = (string) ($e->errorInfo[0] ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $code === '23000'
            || $driverCode === 1062
            || str_contains($message, 'unique')
            || str_contains($message, 'duplicate');
    }
}
