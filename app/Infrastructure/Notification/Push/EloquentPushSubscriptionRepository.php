<?php

namespace App\Infrastructure\Notification\Push;

use App\Domain\Supporting\Notification\Port\PushSubscriptionRepository;
use App\Infrastructure\Notification\Model\EmployeePushSubscriptionModel;

final class EloquentPushSubscriptionRepository implements PushSubscriptionRepository
{
    public function upsert(
        int $employeeId,
        string $endpoint,
        string $p256dh,
        string $auth,
        string $contentEncoding,
        ?string $userAgent,
    ): array {
        $row = EmployeePushSubscriptionModel::query()->updateOrCreate(
            ['endpoint' => $endpoint],
            [
                'employee_id' => $employeeId,
                'p256dh' => $p256dh,
                'auth' => $auth,
                'content_encoding' => $contentEncoding,
                'user_agent' => $userAgent,
            ],
        );

        return [
            'id' => (int) $row->id,
            'endpoint' => (string) $row->endpoint,
        ];
    }

    public function deleteByEmployeeAndEndpoint(int $employeeId, string $endpoint): void
    {
        EmployeePushSubscriptionModel::query()
            ->where('employee_id', $employeeId)
            ->where('endpoint', $endpoint)
            ->delete();
    }
}
