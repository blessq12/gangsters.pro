<?php

namespace App\Application\Client\Event;

/**
 * Integration: client WebPush (витрина) заказан.
 * Delivery — Infrastructure queued listener на QueueName::Push.
 */
final readonly class ClientPushDeliveryRequested
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $clientId,
        public array $payload,
    ) {}
}
