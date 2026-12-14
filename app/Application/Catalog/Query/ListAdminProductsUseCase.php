<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Presenter\CatalogPricePresenter;
use App\Application\Shared\PageParams;
use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;

final class ListAdminProductsUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly ItemPriceRepository $prices,
        private readonly CatalogPresenter $presenter,
        private readonly CatalogPricePresenter $pricePresenter,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int, offset: int, limit: int}
     */
    public function execute(int $offset = 0, int $limit = PageParams::DEFAULT_LIMIT, ?string $q = null): array
    {
        ['offset' => $offset, 'limit' => $limit] = PageParams::normalize($offset, $limit);
        $query = trim((string) ($q ?? ''));
        $needle = $query !== '' ? $query : null;

        $products = $this->items->listProductsPage($offset, $limit, $needle);
        $productIds = [];
        foreach ($products as $product) {
            $productIds[] = $product->id();
        }

        $primaryImages = $this->items->findPrimaryImagesByItemIds($productIds);
        $pricesByProductId = $this->indexPrices($this->prices->listAll());

        $items = [];
        foreach ($products as $product) {
            $row = $this->presenter->adminProduct($product);
            $row = array_merge(
                $row,
                $this->presenter->adminPrimaryImage($primaryImages[$product->id()] ?? null),
            );
            $offers = $pricesByProductId[$product->id()] ?? [];
            $row['prices'] = array_map(
                fn (ItemPrice $offer): array => $this->pricePresenter->itemPrice($offer),
                $offers,
            );
            $items[] = $row;
        }

        return PageParams::wrap(
            $items,
            $this->items->countProducts($needle),
            $offset,
            $limit,
        );
    }

    /**
     * @param  list<ItemPrice>  $prices
     * @return array<int, list<ItemPrice>>
     */
    private function indexPrices(array $prices): array
    {
        $indexed = [];
        foreach ($prices as $price) {
            $indexed[$price->productId()][] = $price;
        }

        return $indexed;
    }
}
