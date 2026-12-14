<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Product;

/**
 * Persistence-порт товаров Catalog.
 * CatalogItem* в Infra — alias таблицы; в Domain сущность — Product.
 */
interface CatalogItemRepository
{
    public function findProductById(int $id): ?Product;

    /**
     * @param  list<int>  $ids
     * @return list<Product>
     */
    public function findActiveProductsByIds(array $ids): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function findProductNamesByIds(array $ids): array;

    /**
     * @return list<Product>
     */
    public function listAllProducts(): array;

    /**
     * @return list<Product>
     */
    public function listProductsPage(int $offset, int $limit, ?string $q = null): array;

    public function countProducts(?string $q = null): int;

    /**
     * Создаёт или обновляет Product; новому назначает id через assignId.
     */
    public function save(Product $product): void;

    /**
     * Снимки изображений без presentation-url (url клеит Presenter).
     *
     * @return list<array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}>
     */
    public function listItemImages(int $itemId): array;

    /**
     * Первое фото по каждому product id (для списков без N+1).
     *
     * @param  list<int>  $itemIds
     * @return array<int, array{path: string, focus_x: float|null, focus_y: float|null}>
     */
    public function findPrimaryImagesByItemIds(array $itemIds): array;

    /**
     * @return array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function addItemImage(int $itemId, string $path, ?float $focusX = null, ?float $focusY = null): array;

    /**
     * @return array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function updateItemImage(
        int $itemId,
        int $imageId,
        ?float $focusX = null,
        ?float $focusY = null,
        ?int $sortOrder = null,
    ): array;

    public function deleteItemImage(int $itemId, int $imageId): void;

    public function deleteProduct(int $id): void;

    /**
     * @return list<int>
     */
    public function listProductIdsByFlagCode(string $code): array;
}
