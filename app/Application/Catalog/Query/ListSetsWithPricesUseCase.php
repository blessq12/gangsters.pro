<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\SetImageRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;

final class ListSetsWithPricesUseCase
{
    public function __construct(
        private readonly SetRepository $sets,
        private readonly SetPriceRepository $prices,
        private readonly SetImageRepository $images,
        private readonly CatalogItemRepository $catalogItems,
        private readonly CatalogReferencePresenter $presenter,
        private readonly CatalogPresenter $catalogPresenter,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function execute(): array
    {
        $all = $this->sets->listAll();
        $setIds = [];
        $lineProductIds = [];
        foreach ($all as $set) {
            $setIds[] = $set->id();
            foreach ($set->lines() as $line) {
                $lineProductIds[] = $line->productId();
            }
        }

        $primaryImages = $this->images->findPrimaryImagesBySetIds($setIds);
        $lineNames = $this->catalogItems->findProductNamesByIds(array_values(array_unique($lineProductIds)));

        $items = [];
        foreach ($all as $set) {
            $row = $this->presenter->set($set);
            $price = $this->prices->find($set->id());
            $row['is_available'] = $price?->isAvailable() ?? false;
            $row['price_kopecks'] = $price?->priceKopecks() ?? 0;
            $row['price_rubles'] = intdiv($price?->priceKopecks() ?? 0, 100);
            $row['has_price'] = $price !== null;
            $row = array_merge(
                $row,
                $this->catalogPresenter->adminPrimaryImage($primaryImages[$set->id()] ?? null),
            );
            $row['lines'] = array_map(
                static function (array $line) use ($lineNames): array {
                    $productId = (int) ($line['catalog_item_id'] ?? 0);

                    return $line + [
                        'product_name' => $lineNames[$productId] ?? '',
                    ];
                },
                is_array($row['lines'] ?? null) ? $row['lines'] : [],
            );
            $items[] = $row;
        }

        return ['items' => $items];
    }
}
