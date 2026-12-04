<?php

namespace App\Infrastructure\Catalog\Provider;

use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Catalog\Repository\TechCardRepository;
use App\Infrastructure\Catalog\Repository\EloquentCatalogItemRepository;
use App\Infrastructure\Catalog\Repository\EloquentCategoryRepository;
use App\Infrastructure\Catalog\Repository\EloquentProductTagRepository;
use App\Infrastructure\Catalog\Repository\EloquentSetRepository;
use App\Infrastructure\Catalog\Repository\EloquentTagRepository;
use App\Infrastructure\Catalog\Repository\EloquentTechCardRepository;
use App\Infrastructure\Catalog\Storage\PublicDiskCatalogImageStorage;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CatalogItemRepository::class, EloquentCatalogItemRepository::class);
        $this->app->bind(TechCardRepository::class, EloquentTechCardRepository::class);
        $this->app->bind(CategoryRepository::class, EloquentCategoryRepository::class);
        $this->app->bind(TagRepository::class, EloquentTagRepository::class);
        $this->app->bind(ProductTagRepository::class, EloquentProductTagRepository::class);
        $this->app->bind(SetRepository::class, EloquentSetRepository::class);
        $this->app->bind(CatalogImageStorage::class, PublicDiskCatalogImageStorage::class);
    }
}
