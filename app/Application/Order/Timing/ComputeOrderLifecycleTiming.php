<?php

namespace App\Application\Order\Timing;

use App\Domain\Core\Order\Enum\OrderStatus;
use App\Shared\ValueObject\PhaseMarks;
use DateTimeImmutable;

/**
 * Фазовые длительности пайпа заказа: phase_marks JSON first, ActivityLog fallback.
 *
 * @phpstan-type ActivityRow array{
 *     action: string,
 *     occurred_at: string,
 *     payload?: array<string, mixed>
 * }
 * @phpstan-type TimingPhase array{
 *     id: string,
 *     label: string,
 *     seconds: int|null,
 *     minutes: int|null,
 *     started_at: string|null,
 *     ended_at: string|null,
 *     state: 'done'|'active'|'pending'|'skipped'
 * }
 * @phpstan-type TimingResult array{
 *     total_seconds: int|null,
 *     total_minutes: int|null,
 *     is_complete: bool,
 *     phases: list<TimingPhase>
 * }
 */
final class ComputeOrderLifecycleTiming
{
    /**
     * @param  list<ActivityRow>  $activityRows  хронологический activity (legacy fallback)
     * @param  PhaseMarks|array<string, mixed>|null  $phaseMarks  write-once JSON на агрегате
     * @return TimingResult
     */
    public function compute(
        DateTimeImmutable $createdAt,
        array $activityRows,
        string $currentStatus,
        string $deliveryMethod = 'courier',
        ?DateTimeImmutable $releasedAt = null,
        ?DateTimeImmutable $paidAt = null,
        ?DateTimeImmutable $now = null,
        PhaseMarks|array|null $phaseMarks = null,
    ): array {
        $now ??= new DateTimeImmutable;
        $stamps = $this->collectStamps($createdAt, $activityRows, $releasedAt, $phaseMarks);
        $isPickup = $deliveryMethod === 'pickup';
        $terminal = in_array($currentStatus, OrderStatus::terminalValues(), true);

        $endAt = $stamps['delivered']
            ?? $stamps['written_off']
            ?? $stamps['cancelled']
            ?? ($terminal ? $now : null);

        $totalSeconds = $this->diffSeconds($createdAt, $endAt ?? ($terminal ? $now : $now));
        // Для открытых заказов total = до сейчас.
        if (! $terminal) {
            $totalSeconds = $this->diffSeconds($createdAt, $now);
            $endAt = null;
        } elseif ($endAt === null) {
            $totalSeconds = $this->diffSeconds($createdAt, $now);
        }

        $phases = [];

        $phases[] = $this->phase(
            id: 'confirmation',
            label: 'Подтверждение',
            startedAt: $createdAt,
            endedAt: $stamps['confirmed'] ?? null,
            currentStatus: $currentStatus,
            activeStatuses: ['new', 'preorder', 'confirmed_preorder'],
            pendingIfMissingStart: false,
            skipWhen: false,
            now: $now,
        );

        $phases[] = $this->phase(
            id: 'awaiting_kitchen',
            label: 'До кухни',
            startedAt: $stamps['confirmed'] ?? null,
            endedAt: $stamps['preparing'] ?? null,
            currentStatus: $currentStatus,
            activeStatuses: ['confirmed'],
            pendingIfMissingStart: true,
            skipWhen: false,
            now: $now,
        );

        $phases[] = $this->phase(
            id: 'cooking',
            label: 'Готовка',
            startedAt: $stamps['preparing'] ?? null,
            endedAt: $stamps['ready'] ?? null,
            currentStatus: $currentStatus,
            activeStatuses: ['preparing'],
            pendingIfMissingStart: true,
            skipWhen: false,
            now: $now,
        );

        $phases[] = $this->phase(
            id: 'packing',
            label: 'Сборка',
            startedAt: $stamps['ready'] ?? null,
            endedAt: $stamps['packed'] ?? null,
            currentStatus: $currentStatus,
            activeStatuses: ['ready'],
            pendingIfMissingStart: true,
            skipWhen: false,
            now: $now,
        );

        if ($isPickup) {
            $phases[] = $this->phase(
                id: 'pickup',
                label: 'Выдача',
                startedAt: $stamps['packed'] ?? null,
                endedAt: $stamps['delivered'] ?? $stamps['cancelled'] ?? null,
                currentStatus: $currentStatus,
                activeStatuses: ['packed'],
                pendingIfMissingStart: true,
                skipWhen: false,
                now: $now,
            );
            $phases[] = $this->skipped('routing', 'Назначение в маршрут');
            $phases[] = $this->skipped('handover', 'Выезд курьера');
            $phases[] = $this->skipped('delivery', 'Доставка');
        } else {
            $phases[] = $this->skipped('pickup', 'Выдача');
            $phases[] = $this->phase(
                id: 'routing',
                label: 'Назначение в маршрут',
                startedAt: $stamps['packed'] ?? null,
                endedAt: $stamps['assigned_to_route'] ?? null,
                currentStatus: $currentStatus,
                activeStatuses: ['packed'],
                pendingIfMissingStart: true,
                skipWhen: false,
                now: $now,
            );
            $phases[] = $this->phase(
                id: 'handover',
                label: 'Выезд курьера',
                startedAt: $stamps['assigned_to_route'] ?? null,
                endedAt: $stamps['in_transit'] ?? null,
                currentStatus: $currentStatus,
                activeStatuses: ['assigned_to_route'],
                pendingIfMissingStart: true,
                skipWhen: false,
                now: $now,
            );
            $phases[] = $this->phase(
                id: 'delivery',
                label: 'Доставка',
                startedAt: $stamps['in_transit'] ?? null,
                endedAt: $stamps['delivered'] ?? $stamps['written_off'] ?? null,
                currentStatus: $currentStatus,
                activeStatuses: ['in_transit'],
                pendingIfMissingStart: true,
                skipWhen: false,
                now: $now,
            );
        }

        if ($paidAt !== null) {
            $payStart = $stamps['confirmed'] ?? $createdAt;
            $phases[] = $this->phase(
                id: 'payment',
                label: 'Оплата',
                startedAt: $payStart,
                endedAt: $paidAt,
                currentStatus: $currentStatus,
                activeStatuses: [],
                pendingIfMissingStart: false,
                skipWhen: false,
                now: $now,
                forceDone: true,
            );
        } else {
            $phases[] = $this->phase(
                id: 'payment',
                label: 'Оплата',
                startedAt: null,
                endedAt: null,
                currentStatus: $currentStatus,
                activeStatuses: [],
                pendingIfMissingStart: true,
                skipWhen: false,
                now: $now,
            );
        }

        // Не тащим skipped в UI-акцент — оставляем в payload, UI может скрыть.
        return [
            'total_seconds' => $totalSeconds,
            'total_minutes' => $this->toMinutes($totalSeconds),
            'is_complete' => $terminal,
            'phases' => $phases,
        ];
    }

    /**
     * @param  list<ActivityRow>  $activityRows
     * @param  PhaseMarks|array<string, mixed>|null  $phaseMarks
     * @return array<string, DateTimeImmutable>
     */
    private function collectStamps(
        DateTimeImmutable $createdAt,
        array $activityRows,
        ?DateTimeImmutable $releasedAt,
        PhaseMarks|array|null $phaseMarks = null,
    ): array {
        $stamps = ['created' => $createdAt];
        $marks = $phaseMarks instanceof PhaseMarks
            ? $phaseMarks
            : PhaseMarks::fromArray($phaseMarks);

        foreach ($marks->toArray() as $phase => $atom) {
            $at = $this->parseAtom($atom);
            if ($at !== null) {
                $this->stampFirst($stamps, $phase, $at);
            }
        }

        foreach ($activityRows as $row) {
            $at = $this->parseAtom((string) ($row['occurred_at'] ?? ''));
            if ($at === null) {
                continue;
            }
            $action = (string) ($row['action'] ?? '');
            $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];

            if ($action === 'order.placed') {
                $this->stampFirst($stamps, 'created', $at);
            }
            if ($action === 'order.confirmed') {
                $this->stampFirst($stamps, 'confirmed', $at);
            }
            if ($action === 'production.ticket_started') {
                $this->stampFirst($stamps, 'preparing', $at);
            }
            if ($action === 'production.ticket_completed') {
                $this->stampFirst($stamps, 'ready', $at);
            }
            if ($action === 'delivery.added_to_route') {
                $this->stampFirst($stamps, 'assigned_to_route', $at);
            }
            if ($action === 'delivery.route_taken') {
                $this->stampFirst($stamps, 'in_transit', $at);
            }
            if ($action === 'delivery.stop_settled') {
                $outcome = is_array($payload['consequences'] ?? null)
                    ? (string) ($payload['consequences']['outcome'] ?? '')
                    : '';
                if ($outcome === 'written_off') {
                    $this->stampFirst($stamps, 'written_off', $at);
                } else {
                    $this->stampFirst($stamps, 'delivered', $at);
                }
            }
            if ($action === 'order.picked_up') {
                $this->stampFirst($stamps, 'delivered', $at);
            }
            if ($action === 'order.cancelled') {
                $this->stampFirst($stamps, 'cancelled', $at);
            }
            if ($action === 'order.status_changed') {
                $to = null;
                if (isset($payload['after']) && is_array($payload['after'])) {
                    $to = isset($payload['after']['status']) ? (string) $payload['after']['status'] : null;
                }
                if ($to === null && isset($payload['consequences']) && is_array($payload['consequences'])) {
                    $to = isset($payload['consequences']['status'])
                        ? (string) $payload['consequences']['status']
                        : null;
                }
                if ($to !== null && $to !== '') {
                    $this->stampFirst($stamps, $to, $at);
                    if ($to === 'confirmed') {
                        $this->stampFirst($stamps, 'confirmed', $at);
                    }
                }
            }
        }

        if ($releasedAt !== null) {
            $this->stampFirst($stamps, 'confirmed', $releasedAt);
        }

        return $stamps;
    }

    /**
     * @param  array<string, DateTimeImmutable>  $stamps
     */
    private function stampFirst(array &$stamps, string $key, DateTimeImmutable $at): void
    {
        if (! isset($stamps[$key])) {
            $stamps[$key] = $at;
        }
    }

    /**
     * @param  list<string>  $activeStatuses
     * @return TimingPhase
     */
    private function phase(
        string $id,
        string $label,
        ?DateTimeImmutable $startedAt,
        ?DateTimeImmutable $endedAt,
        string $currentStatus,
        array $activeStatuses,
        bool $pendingIfMissingStart,
        bool $skipWhen,
        DateTimeImmutable $now,
        bool $forceDone = false,
    ): array {
        if ($skipWhen) {
            return $this->skipped($id, $label);
        }

        if ($forceDone && $startedAt !== null && $endedAt !== null) {
            $seconds = $this->diffSeconds($startedAt, $endedAt);

            return [
                'id' => $id,
                'label' => $label,
                'seconds' => $seconds,
                'minutes' => $this->toMinutes($seconds),
                'started_at' => $startedAt->format(DATE_ATOM),
                'ended_at' => $endedAt->format(DATE_ATOM),
                'state' => 'done',
            ];
        }

        if ($startedAt === null) {
            return [
                'id' => $id,
                'label' => $label,
                'seconds' => null,
                'minutes' => null,
                'started_at' => null,
                'ended_at' => null,
                'state' => $pendingIfMissingStart ? 'pending' : 'pending',
            ];
        }

        if ($endedAt !== null) {
            $seconds = $this->diffSeconds($startedAt, $endedAt);

            return [
                'id' => $id,
                'label' => $label,
                'seconds' => $seconds,
                'minutes' => $this->toMinutes($seconds),
                'started_at' => $startedAt->format(DATE_ATOM),
                'ended_at' => $endedAt->format(DATE_ATOM),
                'state' => 'done',
            ];
        }

        if (in_array($currentStatus, $activeStatuses, true)) {
            $seconds = $this->diffSeconds($startedAt, $now);

            return [
                'id' => $id,
                'label' => $label,
                'seconds' => $seconds,
                'minutes' => $this->toMinutes($seconds),
                'started_at' => $startedAt->format(DATE_ATOM),
                'ended_at' => null,
                'state' => 'active',
            ];
        }

        // Старт есть, конца нет, статус уже дальше — фаза не закрыта stamps'ами.
        if ($this->statusPastPhase($currentStatus, $activeStatuses)) {
            $seconds = $this->diffSeconds($startedAt, $now);

            return [
                'id' => $id,
                'label' => $label,
                'seconds' => $seconds,
                'minutes' => $this->toMinutes($seconds),
                'started_at' => $startedAt->format(DATE_ATOM),
                'ended_at' => null,
                'state' => 'done',
            ];
        }

        return [
            'id' => $id,
            'label' => $label,
            'seconds' => null,
            'minutes' => null,
            'started_at' => $startedAt->format(DATE_ATOM),
            'ended_at' => null,
            'state' => 'pending',
        ];
    }

    /**
     * @return TimingPhase
     */
    private function skipped(string $id, string $label): array
    {
        return [
            'id' => $id,
            'label' => $label,
            'seconds' => null,
            'minutes' => null,
            'started_at' => null,
            'ended_at' => null,
            'state' => 'skipped',
        ];
    }

    /**
     * @param  list<string>  $activeStatuses
     */
    private function statusPastPhase(string $currentStatus, array $activeStatuses): bool
    {
        if ($activeStatuses === []) {
            return false;
        }

        $order = [
            'new',
            'preorder',
            'confirmed_preorder',
            'confirmed',
            'preparing',
            'ready',
            'packed',
            'assigned_to_route',
            'in_transit',
            'delivered',
            'written_off',
            'cancelled',
        ];
        $currentIdx = array_search($currentStatus, $order, true);
        if ($currentIdx === false) {
            return false;
        }
        $maxActive = -1;
        foreach ($activeStatuses as $status) {
            $idx = array_search($status, $order, true);
            if ($idx !== false) {
                $maxActive = max($maxActive, $idx);
            }
        }

        return $maxActive >= 0 && $currentIdx > $maxActive;
    }

    private function diffSeconds(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $seconds = $to->getTimestamp() - $from->getTimestamp();

        return max(0, $seconds);
    }

    private function toMinutes(int $seconds): int
    {
        return (int) floor($seconds / 60);
    }

    private function parseAtom(string $value): ?DateTimeImmutable
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($trimmed);
        } catch (\Exception) {
            return null;
        }
    }
}
