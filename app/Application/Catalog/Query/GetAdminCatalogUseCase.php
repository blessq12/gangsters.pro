<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\TechCardRepository;

/**
 * Полный справочник товаров для админки (без цен и филиалов).
 */
final class GetAdminCatalogUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly TechCardRepository $techCards,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array{products: list<array<string, mixed>>}
     */
    public function execute(): array
    {
        $all = $this->items->listAllProducts();
        $productIds = [];
        foreach ($all as $product) {
            $productIds[] = $product->id();
        }
        $techCards = $this->techCards->findByProductIds($productIds);
        $primaryImages = $this->items->findPrimaryImagesByItemIds($productIds);

        $products = [];
        foreach ($all as $product) {
            $row = $this->presenter->adminProduct($product);
            $row['ingredients'] = $product->ingredients();
            $row['tech_card_search'] = $this->presenter->techCardSearchText(
                $techCards[$product->id()] ?? null,
            );
            $products[] = array_merge(
                $row,
                $this->presenter->adminPrimaryImage($primaryImages[$product->id()] ?? null),
            );
        }

        return ['products' => $products];
    }
}
