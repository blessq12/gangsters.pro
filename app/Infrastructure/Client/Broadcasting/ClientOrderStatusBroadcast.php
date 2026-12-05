<?php

namespace App\Infrastructure\Client\Broadcasting;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Wire: private client.{id} → .client.order_status_changed
 */
final class ClientOrderStatusBroadcast implements ShouldBroadcastNow
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array{order_id: int, status: string, number: string}  $payload
     */
    public function __construct(
        public readonly int $clientId,
        public readonly array $payload,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('client.'.$this->clientId)];
    }

    public function broadcastAs(): string
    {
        return 'client.order_status_changed';
    }

    /**
     * @return array{order_id: int, status: string, number: string}
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
