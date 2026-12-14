<?php

namespace App\Application\Order\Query;

use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Shared\ActivityLog\ActivityEntry;
use App\Application\Shared\ActivityLog\ActivityLogRepository;
use App\Domain\Core\Order\Port\OrderEmployeeNamesPort;
use App\Domain\Core\Order\Repository\OrderNoteRepository;
use App\Domain\Core\Order\Repository\OrderRepository;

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
        $payload['activity'] = $this->presentActivity($orderId);

        return $payload;
    }

    /**
     * @return list<array{
     *     id: int,
     *     action: string,
     *     occurred_at: string,
     *     actor: array{type: string, id: int|null, name: string|null}|null,
     *     source: string|null,
     *     summary: string,
     *     payload: array<string, mixed>
     * }>
     */
    private function presentActivity(int $orderId): array
    {
        $rows = $this->activityLog->listBySubject(ActivityEntry::SUBJECT_ORDER, $orderId);
        $actorIds = [];
        foreach ($rows as $row) {
            if ($row['actor_type'] === ActivityEntry::ACTOR_EMPLOYEE && $row['actor_id'] !== null) {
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

            $actor = null;
            if ($row['actor_type'] !== null) {
                $name = null;
                if ($row['actor_type'] === ActivityEntry::ACTOR_EMPLOYEE && $row['actor_id'] !== null) {
                    $name = $names[(int) $row['actor_id']]['name'] ?? null;
                }
                $actor = [
                    'type' => (string) $row['actor_type'],
                    'id' => $row['actor_id'],
                    'name' => $name,
                ];
            }

            $out[] = [
                'id' => $row['id'],
                'action' => $row['action'],
                'occurred_at' => $row['occurred_at'],
                'actor' => $actor,
                'source' => $row['source'],
                'summary' => $summary,
                'payload' => $payload,
            ];
        }

        return $out;
    }
}
