<?php

namespace App\Infrastructure\Menu\Provider;

use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Port\MenuCatalogLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchMenuRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;
use App\Infrastructure\Menu\Adapter\EloquentMenuBranchLookupPort;
use App\Infrastructure\Menu\Adapter\EloquentMenuCatalogLookupPort;
use App\Infrastructure\Menu\Repository\EloquentBranchCategoryEntryRepository;
use App\Infrastructure\Menu\Repository\EloquentBranchCategoryPlacementRepository;
use App\Infrastructure\Menu\Repository\EloquentBranchEntryTagRepository;
use App\Infrastructure\Menu\Repository\EloquentBranchMenuRepository;
use App\Infrastructure\Menu\Repository\EloquentBranchSetOfferRepository;
use Illuminate\Support\ServiceProvider;

final class MenuServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BranchMenuRepository::class, EloquentBranchMenuRepository::class);
        $this->app->bind(BranchSetOfferRepository::class, EloquentBranchSetOfferRepository::class);
        $this->app->bind(BranchCategoryPlacementRepository::class, EloquentBranchCategoryPlacementRepository::class);
        $this->app->bind(BranchCategoryEntryRepository::class, EloquentBranchCategoryEntryRepository::class);
        $this->app->bind(BranchEntryTagRepository::class, EloquentBranchEntryTagRepository::class);
        $this->app->bind(MenuCatalogLookupPort::class, EloquentMenuCatalogLookupPort::class);
        $this->app->bind(MenuBranchLookupPort::class, EloquentMenuBranchLookupPort::class);
    }
}
