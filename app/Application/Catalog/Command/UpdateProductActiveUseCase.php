<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\DTO\UpdateProductActiveDto;
use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;

final class UpdateProductActiveUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(UpdateProductActiveDto $dto): array
    {
        $existing = $this->items->findProductById($dto->productId);
        if ($existing === null) {
            throw new \InvalidArgumentException('Товар не найден.');
        }

        $status = $dto->isActive ? ProductStatus::Active : ProductStatus::Archived;

        $product = Product::restore(
            id: $existing->id(),
            name: $existing->name(),
            slug: $existing->slug(),
            sku: $existing->sku(),
            status: $status,
            description: $existing->description(),
            nutrition: $existing->nutrition(),
            ingredients: $existing->ingredients(),
            images: $existing->images(),
            weight: $existing->weight(),
            sizeGrid: $existing->sizeGrid(),
            flags: $existing->flags(),
        );

        $this->items->save($product);

        return $this->presenter->adminProduct($product);
    }
}
