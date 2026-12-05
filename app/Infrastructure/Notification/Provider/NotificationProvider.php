<?php

namespace App\Infrastructure\Notification\Provider;

use App\Domain\Supporting\Notification\Port\EmailNotifierPort;
use App\Domain\Supporting\Notification\Port\PushNotifierPort;
use App\Domain\Supporting\Notification\Port\PushSubscriptionRepository;
use App\Domain\Supporting\Notification\Port\RealtimeNotifierPort;
use App\Domain\Supporting\Notification\Port\SmsNotifierPort;
use App\Domain\Supporting\Notification\Port\VapidPublicKeyPort;
use App\Infrastructure\Notification\Push\ConfigVapidPublicKey;
use App\Infrastructure\Notification\Push\EloquentPushSubscriptionRepository;
use App\Infrastructure\Notification\Push\NullEmailNotifier;
use App\Infrastructure\Notification\Push\NullSmsNotifier;
use App\Infrastructure\Notification\Push\WebPushNotifier;
use App\Infrastructure\Notification\Realtime\ReverbRealtimeNotifier;
use Illuminate\Support\ServiceProvider;

final class NotificationProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RealtimeNotifierPort::class, ReverbRealtimeNotifier::class);
        $this->app->bind(PushNotifierPort::class, WebPushNotifier::class);
        $this->app->bind(PushSubscriptionRepository::class, EloquentPushSubscriptionRepository::class);
        $this->app->bind(VapidPublicKeyPort::class, ConfigVapidPublicKey::class);
        $this->app->bind(SmsNotifierPort::class, NullSmsNotifier::class);
        $this->app->bind(EmailNotifierPort::class, NullEmailNotifier::class);
    }
}
