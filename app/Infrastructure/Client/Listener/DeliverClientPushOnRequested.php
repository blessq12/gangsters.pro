<?php

namespace App\Infrastructure\Client\Listener;

use App\Application\Client\Event\ClientPushDeliveryRequested;
use App\Domain\Supporting\Client\Port\ClientPushNotifierPort;
use App\Shared\Queue\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queue push: ClientPushDeliveryRequested → ClientPushNotifierPort.
 */
final class DeliverClientPushOnRequested implements ShouldQueueAfterCommit
{
    /** @var string */
    public $queue = 'push';

    public function __construct(
        private readonly ClientPushNotifierPort $push,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Push->value;
    }

    public function handle(ClientPushDeliveryRequested $event): void
    {
        $started = hrtime(true);

        try {
            $this->push->notifyClient($event->clientId, $event->payload);
        } catch (Throwable $e) {
            Log::warning('ops.push.client_delivery_failed', [
                'client_id' => $event->clientId,
                'type' => $event->payload['type'] ?? null,
                'order_id' => $event->payload['order_id'] ?? null,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        Log::info('ops.notify.timing', [
            'phase' => 'delivery',
            'channel' => QueueName::Push->value,
            'audience' => 'client',
            'client_id' => $event->clientId,
            'type' => $event->payload['type'] ?? null,
            'order_id' => $event->payload['order_id'] ?? null,
            'delivery_ms' => round((hrtime(true) - $started) / 1_000_000, 2),
        ]);
    }
}
