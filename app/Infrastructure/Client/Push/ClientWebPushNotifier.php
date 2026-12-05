<?php

namespace App\Infrastructure\Client\Push;

use App\Domain\Supporting\Client\Port\ClientPushNotifierPort;
use App\Domain\Supporting\Client\Port\ClientPushSubscriptionRepository;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Adapter: payload → Web Push клиенту (та же пара VAPID, что у staff).
 */
final class ClientWebPushNotifier implements ClientPushNotifierPort
{
    public function __construct(
        private readonly ClientPushSubscriptionRepository $subscriptions,
    ) {}

    public function notifyClient(int $clientId, array $payload): void
    {
        if ($clientId < 1) {
            return;
        }

        $rows = $this->subscriptions->listByClientId($clientId);
        if ($rows === []) {
            return;
        }

        $publicKey = (string) config('webpush.vapid.public_key', '');
        $privateKey = (string) config('webpush.vapid.private_key', '');
        $subject = (string) config('webpush.vapid.subject', 'mailto:ops@localhost');

        if ($publicKey === '' || $privateKey === '') {
            return;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $subject,
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('client_webpush.init_failed', ['error' => $e->getMessage()]);

            return;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        foreach ($rows as $row) {
            try {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $row['endpoint'],
                        'publicKey' => $row['p256dh'],
                        'authToken' => $row['auth'],
                        'contentEncoding' => $row['content_encoding'] ?: 'aesgcm',
                    ]),
                    $json,
                );
            } catch (Throwable $e) {
                Log::warning('client_webpush.queue_failed', [
                    'subscription_id' => $row['id'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                $this->subscriptions->deleteByEndpoint($report->getEndpoint());
            }
        }
    }
}
