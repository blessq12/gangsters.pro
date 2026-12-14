<?php

namespace App\Shared\Provider;

use App\Application\Dashboard\Port\DashboardSummaryPort;
use App\Application\Shared\ActivityLog\ActivityActorResolver;
use App\Application\Shared\ActivityLog\ActivityLogRecorder;
use App\Application\Shared\ActivityLog\ActivityLogRepository;
use App\Application\Shared\ActivityLog\DomainEventToActivityMapper;
use App\Application\Shared\DomainEventPublisher;
use App\Application\Shared\IntegrationEventPublisher;
use App\Infrastructure\Shared\ActivityLog\EloquentActivityActorResolver;
use App\Infrastructure\Shared\ActivityLog\EloquentActivityLogRepository;
use App\Infrastructure\Shared\Adapter\EloquentDashboardSummaryPort;
use App\Infrastructure\Shared\Event\LaravelDomainEventPublisher;
use App\Infrastructure\Shared\Event\LaravelIntegrationEventPublisher;
use App\Infrastructure\Shared\Transaction\LaravelTransactionManager;
use App\Shared\Transaction\TransactionManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class SharedProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TransactionManager::class, LaravelTransactionManager::class);
        $this->app->bind(DomainEventPublisher::class, LaravelDomainEventPublisher::class);
        $this->app->bind(IntegrationEventPublisher::class, LaravelIntegrationEventPublisher::class);
        $this->app->bind(DashboardSummaryPort::class, EloquentDashboardSummaryPort::class);
        $this->app->bind(ActivityLogRepository::class, EloquentActivityLogRepository::class);
        $this->app->bind(ActivityActorResolver::class, EloquentActivityActorResolver::class);
        $this->app->singleton(DomainEventToActivityMapper::class);
        $this->app->singleton(ActivityLogRecorder::class);
    }

    public function boot(): void
    {
        $this->registerListenMatrix(config('domain_events.listen', []));
        $this->registerListenMatrix(config('notification.listen', []));
        $this->registerListenMatrix(config('notification.delivery_listen', []));
        $this->registerListenMatrix(config('activity_log.listen', []));
    }

    /**
     * @param  mixed  $listen
     */
    private function registerListenMatrix(mixed $listen): void
    {
        if (! is_array($listen)) {
            return;
        }

        foreach ($listen as $event => $listeners) {
            if (! is_string($event) || ! is_array($listeners)) {
                continue;
            }

            foreach ($listeners as $listener) {
                if (is_string($listener)) {
                    // ShouldQueue → class-string (Laravel CallQueuedListener).
                    // Иначе [$class, 'handle'] — sync callable.
                    if (is_a($listener, ShouldQueue::class, true)) {
                        Event::listen($event, $listener);
                    } else {
                        Event::listen($event, [$listener, 'handle']);
                    }

                    continue;
                }

                if (
                    is_array($listener)
                    && isset($listener[0], $listener[1])
                    && is_string($listener[0])
                    && is_string($listener[1])
                ) {
                    Event::listen($event, [$listener[0], $listener[1]]);
                }
            }
        }
    }
}
