<?php

namespace App\Infrastructure\Broadcasting\Listener;

use App\Domain\Core\Order\Event\OrderNoteAdded;
use App\Infrastructure\Broadcasting\DomainEventToOpsNotificationMapper;
use App\Infrastructure\Broadcasting\OpsNotificationBroadcast;
use App\Infrastructure\Push\WebPushSender;
use Illuminate\Support\Facades\Log;

/**
 * Integration: domain fact → Reverb broadcast + Web Push (один map).
 */
final class BroadcastOpsOnDomainEvent
{
    public function __construct(
        private readonly DomainEventToOpsNotificationMapper $mapper,
        private readonly WebPushSender $webPush,
    ) {}

    public function handle(object $event): void
    {
        foreach ($this->mapper->map($event) as $notification) {
            if ($notification->branchId < 1) {
                continue;
            }

            if ($event instanceof OrderNoteAdded || $notification->audience === 'notes') {
                $channels = array_map(
                    static fn ($ch): string => $ch->name,
                    $notification->broadcastChannels(),
                );
                Log::info('ops.broadcast.note', [
                    'event' => $event::class,
                    'type' => $notification->type,
                    'order_id' => $notification->orderId,
                    'branch_id' => $notification->branchId,
                    'actor_employee_id' => $notification->actorEmployeeId,
                    'audience' => $notification->audience,
                    'channels' => $channels,
                ]);
            }

            event(new OpsNotificationBroadcast($notification));
            $this->webPush->send($notification);
        }
    }
}
