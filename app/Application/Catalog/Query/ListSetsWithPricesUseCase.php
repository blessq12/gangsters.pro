<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;

final class ListSetsWithPricesUseCase
{
    public function __construct(
        private readonly SetRepository $sets,
        private readonly SetPriceRepository $prices,
        private readonly CatalogReferencePresenter $presenter,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function execute(): array
    {
        $items = [];
        foreach ($this->sets->listAll() as $set) {
            $row = $this->presenter->set($set);
            $price = $this->prices->find($set->id());
            $row['is_available'] = $price?->isAvailable() ?? false;
            $row['price_kopecks'] = $price?->priceKopecks() ?? 0;
            $row['price_rubles'] = intdiv($price?->priceKopecks() ?? 0, 100);
            $row['has_price'] = $price !== null;
            $items[] = $row;
        }

        return ['items' => $items];
    }
}