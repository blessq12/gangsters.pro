<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\TechCard;

interface TechCardRepository
{
    /**
     * Legacy / без сетки: карта с size_code = null.
     */
    public function findByProductId(int $productId): ?TechCard;

    public function findByProductAndSize(int $productId, ?string $sizeCode): ?TechCard;

    /**
     * Все техкарты товара (по всем size_code, включая null).
     *
     * @return list<TechCard>
     */
    public function listByProductId(int $productId): array;

    /**
     * @param  list<int>  $productIds
     * @return array<int, TechCard> product_id => TechCard (size_code null; для warehouse без size)
     */
    public function findByProductIds(array $productIds): array;

    /**
     * Полная замена строк техкарты (product, size). Пустые lines — удалить карту этого size.
     */
    public function save(TechCard $techCard): void;

    public function deleteByProductId(int $productId): void;

    public function deleteByProductAndSize(int $productId, ?string $sizeCode): void;
}
