<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\DTO\UpdateProductFlagsDto;
use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;

final class UpdateProductFlagsUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(UpdateProductFlagsDto $dto): array
    {
        $existing = $this->items->findProductById($dto->productId);
        if ($existing === null) {
            throw new \InvalidArgumentException('Товар не найден.');
        }

        $product = Product::restore(
            id: $existing->id(),
            name: $existing->name(),
            slug: $existing->slug(),
            sku: $existing->sku(),
            status: $existing->status(),
            isRoll: $dto->isRoll,
            isHot: $dto->isHot,
            description: $existing->description(),
            nutrition: $existing->nutrition(),
            ingredients: $existing->ingredients(),
            images: $existing->images(),
            weight: $existing->weight(),
        );

        $this->items->save($product);

        return $this->presenter->adminProduct($product);
    }
}
