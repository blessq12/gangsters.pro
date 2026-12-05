<?php

namespace Tests\Unit\Infrastructure\Client\Push;

use App\Domain\Supporting\Client\Port\ClientPushSubscriptionRepository;
use App\Infrastructure\Client\Push\ClientWebPushNotifier;
use PHPUnit\Framework\TestCase;

final class ClientWebPushNotifierTest extends TestCase
{
    public function test_skip_без_подписок_без_исключений(): void
    {
        $repo = $this->emptyRepo();
        $notifier = new ClientWebPushNotifier($repo);
        $notifier->notifyClient(42, [
            'title' => 'Заказ',
            'message' => 'В пути',
        ]);

        $this->assertTrue(true);
    }

    public function test_skip_пустой_client_id(): void
    {
        $repo = new class implements ClientPushSubscriptionRepository
        {
            public int $listCalls = 0;

            public function upsert(
                int $clientId,
                string $endpoint,
                string $p256dh,
                string $auth,
                string $contentEncoding,
                ?string $userAgent,
            ): array {
                return ['id' => 1, 'endpoint' => $endpoint];
            }

            public function deleteByClientAndEndpoint(int $clientId, string $endpoint): void {}

            public function listByClientId(int $clientId): array
            {
                $this->listCalls++;

                return [];
            }

            public function deleteByEndpoint(string $endpoint): void {}
        };

        $notifier = new ClientWebPushNotifier($repo);
        $notifier->notifyClient(0, ['title' => 'x']);

        $this->assertSame(0, $repo->listCalls);
    }

    private function emptyRepo(): ClientPushSubscriptionRepository
    {
        return new class implements ClientPushSubscriptionRepository
        {
            public function upsert(
                int $clientId,
                string $endpoint,
                string $p256dh,
                string $auth,
                string $contentEncoding,
                ?string $userAgent,
            ): array {
                return ['id' => 1, 'endpoint' => $endpoint];
            }

            public function deleteByClientAndEndpoint(int $clientId, string $endpoint): void {}

            public function listByClientId(int $clientId): array
            {
                return [];
            }

            public function deleteByEndpoint(string $endpoint): void {}
        };
    }
}
