<?php

namespace App\Infrastructure\Broadcasting;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Обёртка broadcast: domain events сами по себе ShouldBroadcast не реализуют.
 */
final class OpsNotificationBroadcast implements ShouldBroadcastNow
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly OpsNotificationMessage $notification,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return $this->notification->broadcastChannels();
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
