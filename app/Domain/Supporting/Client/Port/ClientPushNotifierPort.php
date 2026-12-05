<?php

namespace App\Domain\Supporting\Client\Port;

/**
 * Web Push клиенту витрины (не staff Notification BC).
 */
interface ClientPushNotifierPort
{
    /**
     * @param array<string, mixed> $payload JSON для SW (title, message, order_id, status, …)
     */
    public function notifyClient(int $clientId, array $payload): void;
}
