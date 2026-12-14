<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\ValueObject\ProductFlags;

final class UpdateProductFlagsUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        int $productId,
        bool $isRoll,
        bool $isHot,
        bool $isComplement,
        bool $isGift,
        bool $isAccompanying,
        bool $isOnVitrine,
    ): array {
        $existing = $this->items->findProductById($productId);
        if ($existing === null) {
            throw new \InvalidArgumentException('Товар не найден.');
        }

        $product = Product::restore(
            id: $existing->id(),
            name: $existing->name(),
            slug: $existing->slug(),
            sku: $existing->sku(),
            status: $existing->status(),
            description: $existing->description(),
            nutrition: $existing->nutrition(),
            ingredients: $existing->ingredients(),
            images: $existing->images(),
            weight: $existing->weight(),
            sizeGrid: $existing->sizeGrid(),
            flags: new ProductFlags(
                isRoll: $isRoll,
                isHot: $isHot,
                isComplement: $isComplement,
                isGift: $isGift,
                isAccompanying: $isAccompanying,
                isOnVitrine: $isOnVitrine,
            ),
        );

        $this->items->save($product);

        return $this->presenter->adminProduct($product);
    }
}
