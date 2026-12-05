<?php

namespace App\Domain\Supporting\Client\Port;

/**
 * Подписки клиентов на Web Push (public PWA).
 */
interface ClientPushSubscriptionRepository
{
    /**
     * @return array{id: int, endpoint: string}
     */
    public function upsert(
        int $clientId,
        string $endpoint,
        string $p256dh,
        string $auth,
        string $contentEncoding,
        ?string $userAgent,
    ): array;

    public function deleteByClientAndEndpoint(int $clientId, string $endpoint): void;

    /**
     * @return list<array{id: int, endpoint: string, p256dh: string, auth: string, content_encoding: string|null}>
     */
    public function listByClientId(int $clientId): array;

    public function deleteByEndpoint(string $endpoint): void;
}
