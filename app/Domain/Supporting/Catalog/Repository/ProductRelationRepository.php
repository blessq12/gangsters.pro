<?php

namespace App\Domain\Supporting\Catalog\Repository;

/**
 * Направленные связи товара A→B (related), не accompanying_pool.
 */
interface ProductRelationRepository
{
    /**
     * @return list<int> to_product_id в порядке sort_order
     */
    public function listRelatedIds(int $fromProductId): array;

    /**
     * @param  list<int>  $fromProductIds
     * @return array<int, list<int>> from_product_id => to_product_ids (sort_order)
     */
    public function listRelatedIdsByFromProductIds(array $fromProductIds): array;

    /**
     * Полная замена связей from → to[].
     *
     * @param  list<int>  $toProductIds
     */
    public function replaceForProduct(int $fromProductId, array $toProductIds): void;

    public function deleteByProduct(int $productId): void;
}
