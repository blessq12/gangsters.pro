<?php

namespace App\Infrastructure\Notification\Push;

use App\Domain\Supporting\Staff\Enum\StaffRole;
use App\Domain\Supporting\Notification\NotificationMessage;
use App\Domain\Supporting\Notification\Port\PushNotifierPort;
use App\Infrastructure\Notification\Model\EmployeePushSubscriptionModel;
use App\Infrastructure\Staff\Model\EmployeeModel;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Adapter: NotificationMessage → Web Push.
 *
 * Аудитория → роли (employee roles, не active UI role):
 * - administrator → Administrator + Owner
 * - kitchen → Kitchen only (admin без роли kitchen не получает kitchen-push)
 * - courier → recipient_employee_id
 * - notes → Administrator + Owner + Kitchen + Courier
 *
 * Зеркало FE channelKinds / routes/channels.php; silent → no-op.
 */
final class WebPushNotifier implements PushNotifierPort
{
    public function notify(NotificationMessage $notification): void
    {
        if ($notification->silent) {
            return;
        }

        if ($notification->branchId < 1) {
            return;
        }

        if (
            $notification->audience === 'courier'
            && ($notification->recipientEmployeeId === null || $notification->recipientEmployeeId < 1)
        ) {
            return;
        }

        $publicKey = (string) config('webpush.vapid.public_key', '');
        $privateKey = (string) config('webpush.vapid.private_key', '');
        $subject = (string) config('webpush.vapid.subject', 'mailto:ops@localhost');

        if ($publicKey === '' || $privateKey === '') {
            return;
        }

        $employeeIds = $this->resolveEmployeeIds($notification);
        if ($employeeIds === []) {
            return;
        }

        $subscriptions = EmployeePushSubscriptionModel::query()
            ->whereIn('employee_id', $employeeIds)
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $subject,
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('webpush.init_failed', ['error' => $e->getMessage()]);

            return;
        }

        $payload = json_encode($notification->toPayload(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        foreach ($subscriptions as $row) {
            try {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $row->endpoint,
                        'publicKey' => $row->p256dh,
                        'authToken' => $row->auth,
                        'contentEncoding' => $row->content_encoding ?: 'aesgcm',
                    ]),
                    $payload,
                );
            } catch (Throwable $e) {
                Log::warning('webpush.queue_failed', [
                    'subscription_id' => $row->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                EmployeePushSubscriptionModel::query()
                    ->where('endpoint', $report->getEndpoint())
                    ->delete();
            }
        }
    }

    /**
     * @return list<int>
     */
    private function resolveEmployeeIds(NotificationMessage $notification): array
    {
        $actorId = $notification->actorEmployeeId;

        if ($notification->audience === 'courier') {
            $recipientId = $notification->recipientEmployeeId;
            if ($recipientId === null || $recipientId < 1) {
                return [];
            }
            if ($actorId !== null && $actorId === $recipientId) {
                return [];
            }

            $exists = EmployeeModel::query()
                ->whereKey($recipientId)
                ->where('is_active', true)
                ->exists();

            return $exists ? [$recipientId] : [];
        }

        $roles = match ($notification->audience) {
            'administrator' => [StaffRole::Administrator->value, StaffRole::Owner->value],
            'kitchen' => [StaffRole::Kitchen->value],
            'notes' => [
                StaffRole::Administrator->value,
                StaffRole::Owner->value,
                StaffRole::Kitchen->value,
                StaffRole::Courier->value,
            ],
            default => [],
        };

        if ($roles === []) {
            return [];
        }

        $branchId = $notification->branchId;

        $query = EmployeeModel::query()
            ->where('is_active', true)
            ->where(function ($q) use ($branchId): void {
                $q->where('branch_id', $branchId)
                    ->orWhere(function ($ownerQ): void {
                        $ownerQ->whereNull('branch_id')
                            ->whereHas('roleRows', static function ($r): void {
                                $r->where('role', StaffRole::Owner->value);
                            });
                    });
            })
            ->whereHas('roleRows', static function ($r) use ($roles): void {
                $r->whereIn('role', $roles);
            });

        if ($actorId !== null && $actorId > 0) {
            $query->where('id', '!=', $actorId);
        }

        /** @var list<int> $ids */
        $ids = $query->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        return array_values(array_unique($ids));
    }
}
