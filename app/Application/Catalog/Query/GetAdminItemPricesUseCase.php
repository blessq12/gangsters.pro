<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogPricePresenter;
use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;

final class GetAdminItemPricesUseCase
{
    public function __construct(
        private readonly ItemPriceRepository $prices,
        private readonly CatalogPricePresenter $presenter,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function execute(): array
    {
        return [
            'items' => array_map(
                fn (ItemPrice $item): array => $this->presenter->itemPrice($item),
                $this->prices->listAll(),
            ),
        ];
    }
}
