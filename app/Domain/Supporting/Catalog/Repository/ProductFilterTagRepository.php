<?php

namespace App\Domain\Supporting\Catalog\Repository;

interface ProductFilterTagRepository
{
    /**
     * @return list<int>
     */
    public function listTagIdsByProductId(int $productId): array;

    /**
     * @param  list<int>  $productIds
     * @return array<int, list<int>> product_id => filter_tag_ids
     */
    public function listTagIdsByProductIds(array $productIds): array;

    /**
     * @param  list<int>  $tagIds
     */
    public function replaceForProduct(int $productId, array $tagIds): void;
}
