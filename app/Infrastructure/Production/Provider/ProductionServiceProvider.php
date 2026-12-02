<?php

namespace App\Infrastructure\Production\Provider;

use App\Domain\Core\Production\Port\KitchenClassifyPort;
use App\Domain\Core\Production\Port\ProductionOrderSnapshotPort;
use App\Domain\Core\Production\Repository\KitchenTicketRepository;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Domain\Core\Production\Repository\StationShiftRepository;
use App\Infrastructure\Production\Adapter\CatalogKitchenClassifyAdapter;
use App\Infrastructure\Production\Adapter\EloquentProductionOrderSnapshotPort;
use App\Infrastructure\Production\Repository\EloquentKitchenTicketRepository;
use App\Infrastructure\Production\Repository\EloquentOrderKitchenViewRepository;
use App\Infrastructure\Production\Repository\EloquentStationShiftRepository;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use Illuminate\Support\ServiceProvider;

final class ProductionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(KitchenTicketRepository::class, EloquentKitchenTicketRepository::class);
        $this->app->bind(ProductionOrderSnapshotPort::class, EloquentProductionOrderSnapshotPort::class);
        $this->app->bind(OrderKitchenViewRepository::class, EloquentOrderKitchenViewRepository::class);
        $this->app->bind(StationShiftRepository::class, EloquentStationShiftRepository::class);
        $this->app->bind(KitchenClassifyPort::class, CatalogKitchenClassifyAdapter::class);
        $this->app->singleton(KitchenToBeFlag::class, static fn (): KitchenToBeFlag => new KitchenToBeFlag);
    }
}
