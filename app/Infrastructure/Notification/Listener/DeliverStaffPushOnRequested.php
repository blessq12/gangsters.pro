<?php

namespace App\Infrastructure\Notification\Listener;

use App\Application\Notification\Event\StaffPushDeliveryRequested;
use App\Domain\Supporting\Notification\Port\PushNotifierPort;
use App\Shared\Queue\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queue push: StaffPushDeliveryRequested → PushNotifierPort (WebPush).
 * after_commit — не слать до успешного commit write-транзакции.
 */
final class DeliverStaffPushOnRequested implements ShouldQueueAfterCommit
{
    /** @var string */
    public $queue = 'push';

    public function __construct(
        private readonly PushNotifierPort $push,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Push->value;
    }

    public function handle(StaffPushDeliveryRequested $event): void
    {
        $notification = $event->notification;
        $started = hrtime(true);

        try {
            $this->push->notify($notification);
        } catch (Throwable $e) {
            Log::warning('ops.push.delivery_failed', [
                'type' => $notification->type,
                'audience' => $notification->audience,
                'branch_id' => $notification->branchId,
                'order_id' => $notification->orderId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        Log::info('ops.notify.timing', [
            'phase' => 'delivery',
            'channel' => QueueName::Push->value,
            'audience' => 'staff',
            'type' => $notification->type,
            'branch_id' => $notification->branchId,
            'order_id' => $notification->orderId,
            'delivery_ms' => round((hrtime(true) - $started) / 1_000_000, 2),
        ]);
    }
}
