<?php

namespace App\Infrastructure\Order\Provider;

use App\Application\Order\Analytics\AggregateOwnerOrderAnalytics;
use App\Application\Order\Port\DeadLegacyOrderPurgePort;
use App\Application\Order\Port\OwnerAnalyticsPort;
use App\Application\Order\Query\GetOwnerAnalyticsUseCase;
use App\Application\Order\Sla\ComputeOrderSla;
use App\Domain\Core\Order\Port\OrderBranchCommercialRulesPort;
use App\Domain\Core\Order\Port\OrderBranchLookupPort;
use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Core\Order\Port\OrderClientLookupPort;
use App\Domain\Core\Order\Port\OrderDeliveryTariffPort;
use App\Domain\Core\Order\Port\OrderEmployeeNamesPort;
use App\Domain\Core\Order\Port\OrderPaymentSnapshotPort;
use App\Domain\Core\Order\Repository\OrderNoteRepository;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Infrastructure\Order\Adapter\EloquentDeadLegacyOrderPurgePort;
use App\Infrastructure\Order\Adapter\EloquentOwnerAnalyticsPort;
use App\Infrastructure\Order\Adapter\EloquentOrderBranchCommercialRulesPort;
use App\Infrastructure\Order\Adapter\EloquentOrderBranchLookupPort;
use App\Infrastructure\Order\Adapter\EloquentOrderBranchMenuSnapshotPort;
use App\Infrastructure\Order\Adapter\EloquentOrderClientLookupPort;
use App\Infrastructure\Order\Adapter\EloquentOrderDeliveryTariffPort;
use App\Infrastructure\Order\Adapter\EloquentOrderEmployeeNamesPort;
use App\Infrastructure\Order\Adapter\EloquentOrderPaymentSnapshotPort;
use App\Infrastructure\Order\Repository\EloquentOrderNoteRepository;
use App\Infrastructure\Order\Repository\EloquentOrderRepository;
use Illuminate\Support\ServiceProvider;

final class OrderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrderRepository::class, EloquentOrderRepository::class);
        $this->app->bind(OrderNoteRepository::class, EloquentOrderNoteRepository::class);
        $this->app->bind(OrderPaymentSnapshotPort::class, EloquentOrderPaymentSnapshotPort::class);
        $this->app->bind(OrderBranchMenuSnapshotPort::class, EloquentOrderBranchMenuSnapshotPort::class);
        $this->app->bind(OrderDeliveryTariffPort::class, EloquentOrderDeliveryTariffPort::class);
        $this->app->bind(OrderClientLookupPort::class, EloquentOrderClientLookupPort::class);
        $this->app->bind(OrderBranchLookupPort::class, EloquentOrderBranchLookupPort::class);
        $this->app->bind(OrderBranchCommercialRulesPort::class, EloquentOrderBranchCommercialRulesPort::class);
        $this->app->bind(OrderEmployeeNamesPort::class, EloquentOrderEmployeeNamesPort::class);
        $this->app->bind(DeadLegacyOrderPurgePort::class, EloquentDeadLegacyOrderPurgePort::class);
        $this->app->bind(OwnerAnalyticsPort::class, EloquentOwnerAnalyticsPort::class);
        $this->app->singleton(AggregateOwnerOrderAnalytics::class);
        $this->app->singleton(GetOwnerAnalyticsUseCase::class, function ($app): GetOwnerAnalyticsUseCase {
            return new GetOwnerAnalyticsUseCase(
                orders: $app->make(OwnerAnalyticsPort::class),
                aggregator: $app->make(AggregateOwnerOrderAnalytics::class),
                timezone: (string) config('app.timezone', 'UTC'),
                orderBudgetMinutes: (int) config('sla.order_fulfillment_minutes', 90),
                cookBudgetMinutes: (int) config('sla.ticket_cook_minutes', 30),
            );
        });

        $this->app->singleton(ComputeOrderSla::class, function (): ComputeOrderSla {
            return new ComputeOrderSla(
                orderFulfillmentMinutes: (int) config('sla.order_fulfillment_minutes', 90),
                ticketCookMinutes: (int) config('sla.ticket_cook_minutes', 30),
            );
        });
    }
}
