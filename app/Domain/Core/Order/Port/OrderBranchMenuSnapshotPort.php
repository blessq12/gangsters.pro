<?php

namespace App\Domain\Core\Order\Port;

/**
 * Снимок меню/сетов филиала и продуктов каталога для оформления.
 * Order Domain не импортирует Company/Catalog.
 *
 * @phpstan-type OrderMenuItemSnapshot array{
 *     catalog_item_id: int,
 *     is_available: bool,
 *     price_kopecks: int,
 *     size_code: string|null
 * }
 * @phpstan-type OrderBranchSetSnapshot array{
 *     id: int,
 *     name: string,
 *     is_available: bool,
 *     price_kopecks: int,
 *     composition: list<array{product_id: int, quantity: int, size_code: string|null}>
 * }
 * @phpstan-type OrderProductSizeSnapshot array{
 *     code: string,
 *     label: string,
 *     unit: string,
 *     amount: float|null,
 *     sort_order: int,
 *     is_active: bool
 * }
 * @phpstan-type OrderProductSnapshot array{
 *     id: int,
 *     name: string,
 *     sku: string|null,
 *     tags: list<string>,
 *     images: list<string>,
 *     size_grid: list<OrderProductSizeSnapshot>
 * }
 */
interface OrderBranchMenuSnapshotPort
{
    /**
     * @return list<OrderMenuItemSnapshot>
     */
    public function listAvailableByBranch(int $branchId): array;

    /**
     * Legacy: offers с size_code=null.
     *
     * @param  list<int>  $catalogItemIds
     * @return array<int, OrderMenuItemSnapshot> keyed by catalog_item_id
     */
    public function findByBranchAndItemIds(int $branchId, array $catalogItemIds): array;

    public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?array;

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
     * Product id каталога (глобально, без филиала) с тегом $tagCode.
     *
     * @return list<int>
     */
    public function listProductIdsByTagCode(string $tagCode): array;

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
