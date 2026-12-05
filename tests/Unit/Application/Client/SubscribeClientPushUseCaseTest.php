<?php

namespace Tests\Unit\Application\Client;

use App\Application\Client\Command\SubscribeClientPushUseCase;
use App\Domain\Supporting\Client\Port\ClientPushSubscriptionRepository;
use PHPUnit\Framework\TestCase;

final class SubscribeClientPushUseCaseTest extends TestCase
{
    public function test_upsert_делегирует_в_репозиторий(): void
    {
        $repo = new class implements ClientPushSubscriptionRepository
        {
            /** @var array<string, mixed>|null */
            public ?array $captured = null;

            public function upsert(
                int $clientId,
                string $endpoint,
                string $p256dh,
                string $auth,
                string $contentEncoding,
                ?string $userAgent,
            ): array {
                $this->captured = compact(
                    'clientId',
                    'endpoint',
                    'p256dh',
                    'auth',
                    'contentEncoding',
                    'userAgent',
                );

                return ['id' => 7, 'endpoint' => $endpoint];
            }

            public function deleteByClientAndEndpoint(int $clientId, string $endpoint): void {}

            public function listByClientId(int $clientId): array
            {
                return [];
            }

            public function deleteByEndpoint(string $endpoint): void {}
        };

        $useCase = new SubscribeClientPushUseCase($repo);
        $row = $useCase->execute(
            clientId: 15,
            endpoint: 'https://push.example/abc',
            p256dh: 'p256',
            auth: 'auth',
            contentEncoding: 'aesgcm',
            userAgent: 'TestUA',
        );

        $this->assertSame(7, $row['id']);
        $this->assertSame('https://push.example/abc', $row['endpoint']);
        $this->assertNotNull($repo->captured);
        $this->assertSame(15, $repo->captured['clientId']);
        $this->assertSame('p256', $repo->captured['p256dh']);
        $this->assertSame('auth', $repo->captured['auth']);
        $this->assertSame('aesgcm', $repo->captured['contentEncoding']);
        $this->assertSame('TestUA', $repo->captured['userAgent']);
    }
}
