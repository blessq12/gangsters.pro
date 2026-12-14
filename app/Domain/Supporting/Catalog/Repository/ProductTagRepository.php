<?php

namespace App\Domain\Supporting\Catalog\Repository;

/**
 * Назначение тегов словаря на товар каталога (без branch).
 */
interface ProductTagRepository
{
    /**
     * @return list<int>
     */
    public function findTagIdsByProductId(int $productId): array;

    /**
     * @param  list<int>  $productIds
     * @return array<int, list<string>> product id → коды тегов
     */
    public function findTagCodesByProductIds(array $productIds): array;

    /**
     * @param  list<int>  $productIds
     * @return array<int, list<array{id: int, code: string, label: string, color: string}>>
     */
    public function findTagRowsByProductIds(array $productIds): array;

    /**
     * @return list<int>
     */
    public function listProductIdsByTagCode(string $tagCode): array;

    /**
     * Полная замена набора тегов товара.
     *
     * @param  list<int>  $tagIds
     */
    public function replaceForProduct(int $productId, array $tagIds): void;
}
