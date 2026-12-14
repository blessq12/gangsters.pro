<?php

namespace App\Infrastructure\Catalog\Provider;

use App\Domain\Supporting\Catalog\Port\CatalogBranchLookupPort;
use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryEntryRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\EntryTagRepository;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;
use App\Domain\Supporting\Catalog\Repository\ProductRelationRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetImageRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Catalog\Repository\TechCardRepository;
use App\Infrastructure\Catalog\Adapter\EloquentCatalogBranchLookupPort;
use App\Infrastructure\Catalog\Repository\EloquentCatalogItemRepository;
use App\Infrastructure\Catalog\Repository\EloquentCategoryEntryRepository;
use App\Infrastructure\Catalog\Repository\EloquentCategoryRepository;
use App\Infrastructure\Catalog\Repository\EloquentEntryTagRepository;
use App\Infrastructure\Catalog\Repository\EloquentItemPriceRepository;
use App\Infrastructure\Catalog\Repository\EloquentProductRelationRepository;
use App\Infrastructure\Catalog\Repository\EloquentProductTagRepository;
use App\Infrastructure\Catalog\Repository\EloquentSetImageRepository;
use App\Infrastructure\Catalog\Repository\EloquentSetPriceRepository;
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
        $this->app->bind(ItemPriceRepository::class, EloquentItemPriceRepository::class);
        $this->app->bind(SetPriceRepository::class, EloquentSetPriceRepository::class);
        $this->app->bind(SetImageRepository::class, EloquentSetImageRepository::class);
        $this->app->bind(ProductRelationRepository::class, EloquentProductRelationRepository::class);
        $this->app->bind(CategoryEntryRepository::class, EloquentCategoryEntryRepository::class);
        $this->app->bind(EntryTagRepository::class, EloquentEntryTagRepository::class);
        $this->app->bind(CatalogBranchLookupPort::class, EloquentCatalogBranchLookupPort::class);
        $this->app->bind(CatalogImageStorage::class, PublicDiskCatalogImageStorage::class);
    }
}
