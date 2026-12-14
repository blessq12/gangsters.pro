<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductRelationRepository;

final class ReplaceProductRelationsUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $products,
        private readonly ProductRelationRepository $relations,
    ) {}

    /**
     * @param  list<int>  $relatedIds
     * @return array{product_id: int, related_product_ids: list<int>}
     */
    public function execute(int $productId, array $relatedIds): array
    {
        if ($this->products->findProductById($productId) === null) {
            throw new \InvalidArgumentException('Товар не найден.');
        }

        $normalized = [];
        foreach ($relatedIds as $id) {
            $id = (int) $id;
            if ($id < 1 || $id === $productId) {
                continue;
            }
            if ($this->products->findProductById($id) === null) {
                throw new \InvalidArgumentException('Связанный товар не найден: '.$id.'.');
            }
            $normalized[$id] = $id;
        }

        $this->relations->replaceForProduct($productId, array_values($normalized));

        return [
            'product_id' => $productId,
            'related_product_ids' => $this->relations->listRelatedIds($productId),
        ];
    }
}
