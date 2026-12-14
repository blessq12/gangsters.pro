<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogPricePresenter;
use App\Domain\Supporting\Catalog\Entity\SetPrice;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;

final class SaveSetPriceUseCase
{
    public function __construct(
        private readonly SetRepository $sets,
        private readonly SetPriceRepository $prices,
        private readonly CatalogPricePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(int $setId, bool $isAvailable, int $priceKopecks): array
    {
        if ($this->sets->findById($setId) === null) {
            throw new \InvalidArgumentException('Набор не найден.');
        }

        $price = new SetPrice($setId, $isAvailable, $priceKopecks);
        $this->prices->save($price);

        $saved = $this->prices->find($setId);
        if ($saved === null) {
            throw new \LogicException('Цена набора не сохранилась.');
        }

        return $this->presenter->setPrice($saved);
    }
}
