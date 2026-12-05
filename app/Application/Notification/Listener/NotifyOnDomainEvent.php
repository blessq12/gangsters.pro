<?php

namespace App\Application\Notification\Listener;

use App\Application\Notification\Mapper\DomainEventToNotificationMapper;
use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Domain\Supporting\Notification\Port\PushNotifierPort;
use App\Domain\Supporting\Notification\Port\RealtimeNotifierPort;
use Illuminate\Support\Facades\Log;

/**
 * Единственный handler матрицы notification.listen:
 * Domain Event → Mapper → Realtime + Push.
 */
final class NotifyOnDomainEvent
{
    public function __construct(
        private readonly DomainEventToNotificationMapper $mapper,
        private readonly RealtimeNotifierPort $realtime,
        private readonly PushNotifierPort $push,
    ) {}

    public function handle(object $event): void
    {
        foreach ($this->mapper->map($event) as $notification) {
            if ($notification->branchId < 1) {
                continue;
            }

            if ($event instanceof OrderNoteAdded || $notification->audience === 'notes') {
                $kind = $notification->realtimeChannelKind();
                Log::info('ops.broadcast.note', [
                    'event' => $event::class,
                    'type' => $notification->type,
                    'order_id' => $notification->orderId,
                    'branch_id' => $notification->branchId,
                    'actor_employee_id' => $notification->actorEmployeeId,
                    'audience' => $notification->audience,
                    'channels' => $kind !== null
                        ? ['private-branch.'.$notification->branchId.'.'.$kind]
                        : [],
                ]);
            }

            $this->realtime->notify($notification);
            $this->push->notify($notification);
        }
    }
}
