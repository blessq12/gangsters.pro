<?php

namespace App\Infrastructure\Analytics\Provider;

use App\Application\Analytics\ComputeOrderSla;
use App\Domain\Supporting\Analytics\Repository\OrderTransitionFactRepository;
use App\Domain\Supporting\Analytics\Repository\TicketLineTimingFactRepository;
use App\Infrastructure\Analytics\Repository\EloquentOrderTransitionFactRepository;
use App\Infrastructure\Analytics\Repository\EloquentTicketLineTimingFactRepository;
use Illuminate\Support\ServiceProvider;

final class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrderTransitionFactRepository::class, EloquentOrderTransitionFactRepository::class);
        $this->app->bind(TicketLineTimingFactRepository::class, EloquentTicketLineTimingFactRepository::class);

        $this->app->singleton(ComputeOrderSla::class, function (): ComputeOrderSla {
            return new ComputeOrderSla(
                transitions: $this->app->make(OrderTransitionFactRepository::class),
                orderFulfillmentMinutes: (int) config('sla.order_fulfillment_minutes', 90),
                ticketCookMinutes: (int) config('sla.ticket_cook_minutes', 30),
            );
        });
    }
}
