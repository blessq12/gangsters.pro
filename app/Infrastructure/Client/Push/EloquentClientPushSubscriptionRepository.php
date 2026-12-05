<?php

namespace App\Infrastructure\Client\Push;

use App\Domain\Supporting\Client\Port\ClientPushSubscriptionRepository;
use App\Infrastructure\Client\Model\ClientPushSubscriptionModel;

final class EloquentClientPushSubscriptionRepository implements ClientPushSubscriptionRepository
{
    public function upsert(
        int $clientId,
        string $endpoint,
        string $p256dh,
        string $auth,
        string $contentEncoding,
        ?string $userAgent,
    ): array {
        $row = ClientPushSubscriptionModel::query()->updateOrCreate(
            ['endpoint' => $endpoint],
            [
                'client_id' => $clientId,
                'p256dh' => $p256dh,
                'auth' => $auth,
                'content_encoding' => $contentEncoding,
                'user_agent' => $userAgent,
            ],
        );

        return [
            'id' => (int) $row->id,
            'endpoint' => (string) $row->endpoint,
        ];
    }

    public function deleteByClientAndEndpoint(int $clientId, string $endpoint): void
    {
        ClientPushSubscriptionModel::query()
            ->where('client_id', $clientId)
            ->where('endpoint', $endpoint)
            ->delete();
    }

    public function listByClientId(int $clientId): array
    {
        return ClientPushSubscriptionModel::query()
            ->where('client_id', $clientId)
            ->get()
            ->map(static fn (ClientPushSubscriptionModel $row): array => [
                'id' => (int) $row->id,
                'endpoint' => (string) $row->endpoint,
                'p256dh' => (string) $row->p256dh,
                'auth' => (string) $row->auth,
                'content_encoding' => $row->content_encoding !== null
                    ? (string) $row->content_encoding
                    : null,
            ])
            ->all();
    }

    public function deleteByEndpoint(string $endpoint): void
    {
        ClientPushSubscriptionModel::query()
            ->where('endpoint', $endpoint)
            ->delete();
    }
}
