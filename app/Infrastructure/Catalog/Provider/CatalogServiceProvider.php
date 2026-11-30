<?php

namespace App\Infrastructure\Catalog\Provider;

use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\TechCardRepository;
use App\Infrastructure\Catalog\Repository\EloquentCatalogItemRepository;
use App\Infrastructure\Catalog\Repository\EloquentTechCardRepository;
use App\Infrastructure\Catalog\Storage\PublicDiskCatalogImageStorage;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CatalogItemRepository::class, EloquentCatalogItemRepository::class);
        $this->app->bind(TechCardRepository::class, EloquentTechCardRepository::class);
        $this->app->bind(CatalogImageStorage::class, PublicDiskCatalogImageStorage::class);
    }
}
