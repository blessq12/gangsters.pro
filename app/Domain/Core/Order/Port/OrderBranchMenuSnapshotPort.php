<?php

namespace App\Domain\Core\Order\Port;

/**
 * Снимок меню/сетов филиала и продуктов каталога для оформления.
 * Order Domain не импортирует Company/Catalog.
 *
 * @phpstan-type OrderMenuItemSnapshot array{
 *     catalog_item_id: int,
 *     is_available: bool,
 *     price_kopecks: int
 * }
 * @phpstan-type OrderBranchSetSnapshot array{
 *     id: int,
 *     name: string,
 *     is_available: bool,
 *     price_kopecks: int,
 *     composition: list<array{product_id: int, quantity: int}>
 * }
 * @phpstan-type OrderProductSnapshot array{
 *     id: int,
 *     name: string,
 *     sku: string|null,
 *     is_roll: bool,
 *     images: list<string>
 * }
 */
interface OrderBranchMenuSnapshotPort
{
    /**
     * @return list<OrderMenuItemSnapshot>
     */
    public function listAvailableByBranch(int $branchId): array;

    /**
     * @param  list<int>  $catalogItemIds
     * @return array<int, OrderMenuItemSnapshot> keyed by catalog_item_id
     */
    public function findByBranchAndItemIds(int $branchId, array $catalogItemIds): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, OrderBranchSetSnapshot> keyed by set id
     */
    public function findAvailableSetsByBranchAndIds(int $branchId, array $ids): array;

    /**
     * @return array<int, OrderBranchSetSnapshot> keyed by set id
     */
    public function listAvailableSetsByBranch(int $branchId): array;

    /**
     * Product id из ролевой категории меню филиала (complement|gift).
     *
     * @return list<int>
     */
    public function listProductIdsByRole(int $branchId, string $role): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, OrderProductSnapshot> keyed by product id
     */
    public function findActiveProductsByIds(array $ids): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, string> keyed by product id
     */
    public function findProductNamesByIds(array $ids): array;
}
