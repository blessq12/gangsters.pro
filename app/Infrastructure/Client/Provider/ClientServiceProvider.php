<?php

namespace App\Infrastructure\Client\Provider;

use App\Domain\Supporting\Client\Port\ClientOrdersPort;
use App\Domain\Supporting\Client\Port\ClientPushNotifierPort;
use App\Domain\Supporting\Client\Port\ClientPushSubscriptionRepository;
use App\Domain\Supporting\Client\Repository\ClientRepository;
use App\Infrastructure\Client\Adapter\EloquentClientOrdersPort;
use App\Infrastructure\Client\Push\ClientWebPushNotifier;
use App\Infrastructure\Client\Push\EloquentClientPushSubscriptionRepository;
use App\Infrastructure\Client\Repository\EloquentClientRepository;
use Illuminate\Support\ServiceProvider;

final class ClientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClientRepository::class, EloquentClientRepository::class);
        $this->app->bind(ClientOrdersPort::class, EloquentClientOrdersPort::class);
        $this->app->bind(ClientPushSubscriptionRepository::class, EloquentClientPushSubscriptionRepository::class);
        $this->app->bind(ClientPushNotifierPort::class, ClientWebPushNotifier::class);
    }
}
