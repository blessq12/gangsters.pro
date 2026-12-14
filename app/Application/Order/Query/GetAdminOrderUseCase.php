<?php

namespace App\Application\Order\Query;

use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Shared\ActivityLog\ActivityEntry;
use App\Application\Shared\ActivityLog\ActivityLogRepository;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Port\OrderEmployeeNamesPort;
use App\Domain\Core\Order\Repository\OrderNoteRepository;
use App\Domain\Core\Order\Repository\OrderRepository;
use DateTimeImmutable;

final class GetAdminOrderUseCase
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderNoteRepository $notes,
        private readonly ActivityLogRepository $activityLog,
        private readonly OrderEmployeeNamesPort $employeeNames,
        private readonly AdminOrderPresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(int $orderId): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null) {
            throw new \InvalidArgumentException('Заказ не найден.');
        }

        $payload = $this->presenter->present($order);
        $payload['notes'] = $this->notes->listByOrderId($orderId);
        $payload['activity'] = $this->presentActivity($order);

        return $payload;
    }

    /**
     * @return list<array{
     *     id: int,
     *     action: string,
     *     occurred_at: string,
     *     minutes_from_created: int,
     *     actor: array{type: string, id: int|null, name: string|null, label: string}|null,
     *     source: string|null,
     *     summary: string,
     *     payload: array<string, mixed>
     * }>
     */
    private function presentActivity(Order $order): array
    {
        $orderId = (int) $order->id();
        $createdAt = $order->createdAt();
        $rows = $this->activityLog->listBySubject(ActivityEntry::SUBJECT_ORDER, $orderId);

        $actorIds = [];
        foreach ($rows as $row) {
            if ($row['actor_id'] !== null && $row['actor_id'] > 0) {
                $actorIds[] = (int) $row['actor_id'];
            }
        }
        $names = $actorIds === [] ? [] : $this->employeeNames->findAuthorsByIds(array_values(array_unique($actorIds)));

        $out = [];
        foreach ($rows as $row) {
            $payload = is_array($row['payload']) ? $row['payload'] : [];
            $summary = isset($payload['summary']) && is_string($payload['summary'])
                ? $payload['summary']
                : $row['action'];

            $actorType = $row['actor_type'] !== null ? (string) $row['actor_type'] : ActivityEntry::ACTOR_SYSTEM;
            $labelFromPayload = isset($payload['actor_label']) && is_string($payload['actor_label'])
                ? $payload['actor_label']
                : ActivityEntry::actorLabel($actorType);

            $name = null;
            if ($row['actor_id'] !== null && $row['actor_id'] > 0) {
                $name = $names[(int) $row['actor_id']]['name'] ?? null;
            }
            if ($name === null && isset($payload['actor_name']) && is_string($payload['actor_name'])) {
                $name = $payload['actor_name'];
            }

            $occurredAt = $this->parseAtom((string) $row['occurred_at']) ?? $createdAt;
            $minutes = $this->minutesFromCreated($createdAt, $occurredAt);

            $out[] = [
                'id' => $row['id'],
                'action' => $row['action'],
                'occurred_at' => $row['occurred_at'],
                'minutes_from_created' => $minutes,
                'actor' => [
                    'type' => $actorType,
                    'id' => $row['actor_id'],
                    'name' => $name,
                    'label' => $labelFromPayload,
                ],
                'source' => $row['source'],
                'summary' => $summary,
                'payload' => $payload,
            ];
        }

        return $out;
    }

    private function minutesFromCreated(DateTimeImmutable $createdAt, DateTimeImmutable $occurredAt): int
    {
        $seconds = $occurredAt->getTimestamp() - $createdAt->getTimestamp();
        if ($seconds <= 0) {
            return 0;
        }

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
