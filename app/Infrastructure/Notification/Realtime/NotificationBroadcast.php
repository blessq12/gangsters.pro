<?php

namespace App\Infrastructure\Notification\Realtime;

use App\Domain\Supporting\Notification\NotificationMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Reverb wrapper. broadcastAs = ops.notification (wire contract).
 */
final class NotificationBroadcast implements ShouldBroadcastNow
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly NotificationMessage $notification,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return RealtimeChannelMap::privateChannels($this->notification);
    }

    public function broadcastAs(): string
    {
        return 'ops.notification';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->notification->toPayload();
    }
}
