<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\ProductFlagCodes;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\ValueObject\ProductImage;
use App\Infrastructure\Catalog\Mapper\CatalogProductMapper;
use App\Infrastructure\Catalog\Model\CatalogItemImageModel;
use App\Infrastructure\Catalog\Model\CatalogItemModel;
use App\Infrastructure\Catalog\Model\CatalogItemSizeModel;
use App\Infrastructure\Catalog\Support\CatalogStoredImagePath;
use Illuminate\Support\Str;

final class EloquentCatalogItemRepository implements CatalogItemRepository
{
    public function __construct(
        private readonly CatalogProductMapper $productMapper,
        private readonly CatalogImageStorage $imageStorage,
    ) {}

    public function findProductById(int $id): ?Product
    {
        $row = CatalogItemModel::query()->with('sizes')->find($id);

        if (! $row instanceof CatalogItemModel) {
            return null;
        }

        $images = $this->loadImagesByItemIds([$id]);

        return $this->productMapper->toDomain($row, $images[$id] ?? []);
    }

    public function findActiveProductsByIds(array $ids): array
    {
        $ids = $this->normalizeIds($ids);
        if ($ids === []) {
            return [];
        }

        $rows = CatalogItemModel::query()
            ->with('sizes')
            ->where('status', ProductStatus::Active->value)
            ->whereNull('archived_at')
            ->whereIn('id', $ids)
            ->get();

        $imagesByItem = $this->loadImagesByItemIds($ids);

        return $this->mapProductsPreservingOrder($rows, $ids, $imagesByItem);
    }

    public function findProductNamesByIds(array $ids): array
    {
        $ids = $this->normalizeIds($ids);
        if ($ids === []) {
            return [];
        }

        $rows = CatalogItemModel::query()
            ->whereIn('id', $ids)
            ->get(['id', 'name']);

        $names = [];

        foreach ($rows as $row) {
            if (! $row instanceof CatalogItemModel) {
                continue;
            }

            $name = trim((string) $row->name);
            if ($name === '') {
                continue;
            }

            $names[(int) $row->id] = $name;
        }

        return $names;
    }

    public function listAllProducts(): array
    {
        return $this->listProductsPage(0, max(1, $this->countProducts()));
    }

    public function listProductsPage(int $offset, int $limit, ?string $q = null): array
    {
        $query = CatalogItemModel::query()->with('sizes')->orderBy('id');
        $this->applyItemNameSearch($query, $q);

        $rows = $query
            ->offset(max(0, $offset))
            ->limit(max(1, $limit))
            ->get();

        $products = [];

        foreach ($rows as $row) {
            if (! $row instanceof CatalogItemModel) {
                continue;
            }

            $products[] = $this->productMapper->toDomain($row);
        }

        return $products;
    }

    public function countProducts(?string $q = null): int
    {
        $query = CatalogItemModel::query();
        $this->applyItemNameSearch($query, $q);

        return (int) $query->count();
    }

    public function save(Product $product): void
    {
        if (! $product->hasId()) {
            $row = new CatalogItemModel;
            $row->slug = $this->uniqueItemSlug($product->name());
            $this->fillRowFromProduct($row, $product, preserveArchivedAt: false);
            if ($row->sku === null || trim((string) $row->sku) === '') {
                $row->sku = $row->slug;
            }
            $row->save();
            $product->assignId((int) $row->id);
            $this->writeSizes((int) $row->id, $product->sizeGrid());

            return;
        }

        $row = $this->requireItem($product->id());
        $this->fillRowFromProduct($row, $product, preserveArchivedAt: true);
        $row->save();
        $this->writeSizes((int) $row->id, $product->sizeGrid());
    }

    public function listItemImages(int $itemId): array
    {
        $this->requireItem($itemId);

        return CatalogItemImageModel::query()
            ->where('item_id', $itemId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CatalogItemImageModel $row): array => $this->imageRowPayload($row))
            ->all();
    }

    public function findPrimaryImagesByItemIds(array $itemIds): array
    {
        $itemIds = $this->normalizeIds($itemIds);
        if ($itemIds === []) {
            return [];
        }

        $rows = CatalogItemImageModel::query()
            ->whereIn('item_id', $itemIds)
            ->orderBy('item_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            if (! $row instanceof CatalogItemImageModel) {
                continue;
            }
            $itemId = (int) $row->item_id;
            if (isset($result[$itemId])) {
                continue;
            }
            $presented = $this->imageRowPayload($row);
            if ($presented['path'] === '') {
                continue;
            }
            $result[$itemId] = [
                'path' => $presented['path'],
                'focus_x' => $presented['focus_x'],
                'focus_y' => $presented['focus_y'],
            ];
        }

        return $result;
    }

    public function addItemImage(int $itemId, string $path, ?float $focusX = null, ?float $focusY = null): array
    {
        $this->requireItem($itemId);
        $normalized = CatalogStoredImagePath::normalize($path);
        if ($normalized === null) {
            throw new \InvalidArgumentException('Некорректный путь изображения.');
        }

        // Валидация path/focus через Domain VO.
        $probe = new ProductImage($normalized, 0, $focusX, $focusY);

        $maxSort = (int) CatalogItemImageModel::query()->where('item_id', $itemId)->max('sort_order');
        [$rawX, $rawY] = $probe->rawFocusPair();
        $focus = null;
        if ($rawX !== null && $rawY !== null) {
            $focus = ['x' => $rawX, 'y' => $rawY];
        }

        $row = CatalogItemImageModel::query()->create([
            'item_id' => $itemId,
            'disk' => 'public',
            'path' => $normalized,
            'sort_order' => $maxSort + 1,
            'focus' => $focus,
        ]);

        return $this->imageRowPayload($row);
    }

    public function updateItemImage(
        int $itemId,
        int $imageId,
        ?float $focusX = null,
        ?float $focusY = null,
        ?int $sortOrder = null,
    ): array {
        $row = CatalogItemImageModel::query()
            ->where('item_id', $itemId)
            ->whereKey($imageId)
            ->first();
        if (! $row instanceof CatalogItemImageModel) {
            throw new \InvalidArgumentException('Изображение не найдено.');
        }

        if ($focusX !== null || $focusY !== null) {
            $probe = new ProductImage(
                path: CatalogStoredImagePath::normalize($row->path) ?? 'tmp',
                sortOrder: (int) $row->sort_order,
                focusX: $focusX,
                focusY: $focusY,
            );
            [$rawX, $rawY] = $probe->rawFocusPair();
            $row->focus = ($rawX !== null && $rawY !== null) ? ['x' => $rawX, 'y' => $rawY] : null;
        }
        if ($sortOrder !== null) {
            $row->sort_order = $sortOrder;
        }
        $row->save();

        return $this->imageRowPayload($row);
    }

    public function deleteItemImage(int $itemId, int $imageId): void
    {
        $row = CatalogItemImageModel::query()
            ->where('item_id', $itemId)
            ->whereKey($imageId)
            ->first();
        if (! $row instanceof CatalogItemImageModel) {
            throw new \InvalidArgumentException('Изображение не найдено.');
        }

        $path = CatalogStoredImagePath::normalize($row->path);
        $row->delete();
        if ($path !== null) {
            $this->imageStorage->delete($path);
        }
    }

    public function listProductIdsByFlagCode(string $code): array
    {
        $column = ProductFlagCodes::column($code);
        if ($column === null) {
            return [];
        }

        return CatalogItemModel::query()
            ->where($column, true)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function deleteProduct(int $id): void
    {
        $product = $this->findProductById($id);
        if ($product === null) {
            throw new \InvalidArgumentException('Товар не найден.');
        }

        $paths = [];
        $images = CatalogItemImageModel::query()->where('item_id', $id)->get();
        foreach ($images as $image) {
            if (! $image instanceof CatalogItemImageModel) {
                continue;
            }
            $path = CatalogStoredImagePath::normalize($image->path);
            if ($path !== null) {
                $paths[] = $path;
            }
        }

        $this->requireItem($id)->delete();

        foreach ($paths as $path) {
            $this->imageStorage->delete($path);
        }
    }

    private function fillRowFromProduct(CatalogItemModel $row, Product $product, bool $preserveArchivedAt): void
    {
        $payload = $this->productMapper->toPersistence($product);
        $archivedAt = $payload['archived_at'];
        if ($preserveArchivedAt && $product->status() === ProductStatus::Archived) {
            $archivedAt = $row->archived_at ?? $archivedAt;
        }

        $row->fill([
            'name' => $payload['name'],
            'status' => $payload['status'],
            'description' => $payload['description'],
            'weight' => $payload['weight'],
            'archived_at' => $archivedAt,
            'is_roll' => $payload['is_roll'],
            'is_hot' => $payload['is_hot'],
            'is_complement' => $payload['is_complement'],
            'is_gift' => $payload['is_gift'],
            'is_accompanying' => $payload['is_accompanying'],
            'is_on_vitrine' => $payload['is_on_vitrine'],
        ]);

        if ($payload['sku'] !== null) {
            $row->sku = $payload['sku'];
        }

        $row->ingredients = $payload['ingredients'];
        $row->nutrition = $payload['nutrition'];
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];

        foreach ($ids as $id) {
            if (! is_numeric($id)) {
                continue;
            }

            $intId = (int) $id;
            if ($intId > 0) {
                $normalized[] = $intId;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @param  list<int>  $itemIds
     * @return array<int, list<ProductImage>>
     */
    private function loadImagesByItemIds(array $itemIds): array
    {
        $itemIds = $this->normalizeIds($itemIds);
        if ($itemIds === []) {
            return [];
        }

        $rows = CatalogItemImageModel::query()
            ->whereIn('item_id', $itemIds)
            ->orderBy('item_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $map = [];

        foreach ($rows as $row) {
            if (! $row instanceof CatalogItemImageModel) {
                continue;
            }

            $path = CatalogStoredImagePath::normalize($row->path);
            if ($path === null) {
                continue;
            }

            $itemId = (int) $row->item_id;
            $map[$itemId] ??= [];
            [$focusX, $focusY] = $this->resolveImageFocus($row);
            $map[$itemId][] = new ProductImage(
                path: $path,
                sortOrder: (int) $row->sort_order,
                focusX: $focusX,
                focusY: $focusY,
            );
        }

        return $map;
    }

    /**
     * @param  iterable<CatalogItemModel>  $rows
     * @param  list<int>  $order
     * @param  array<int, list<ProductImage>>  $imagesByItem
     * @return list<Product>
     */
    private function mapProductsPreservingOrder(iterable $rows, array $order, array $imagesByItem): array
    {
        $byId = [];

        foreach ($rows as $row) {
            if (! $row instanceof CatalogItemModel) {
                continue;
            }

            $id = (int) $row->id;
            $byId[$id] = $this->productMapper->toDomain($row, $imagesByItem[$id] ?? []);
        }

        $ordered = [];
        foreach ($order as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }

    /**
     * @return array{0: ?float, 1: ?float}
     */
    private function resolveImageFocus(CatalogItemImageModel $row): array
    {
        $focus = is_array($row->focus) ? $row->focus : null;
        if ($focus === null) {
            return [null, null];
        }

        $rawX = $focus['x'] ?? null;
        $rawY = $focus['y'] ?? null;

        if ($rawX === null || $rawY === null) {
            return [null, null];
        }

        $focusX = (float) $rawX;
        $focusY = (float) $rawY;

        if ($focusX < 0.0 || $focusX > 100.0 || $focusY < 0.0 || $focusY > 100.0) {
            return [null, null];
        }

        return [$focusX, $focusY];
    }

    /**
     * @return array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    private function imageRowPayload(CatalogItemImageModel $row): array
    {
        $path = CatalogStoredImagePath::normalize($row->path) ?? '';
        [$focusX, $focusY] = $this->resolveImageFocus($row);

        return [
            'id' => (int) $row->id,
            'path' => $path,
            'sort_order' => (int) $row->sort_order,
            'focus_x' => $focusX,
            'focus_y' => $focusY,
        ];
    }

    private function requireItem(int $itemId): CatalogItemModel
    {
        $row = CatalogItemModel::query()->find($itemId);
        if (! $row instanceof CatalogItemModel) {
            throw new \InvalidArgumentException('Товар не найден.');
        }

        return $row;
    }

    private function applyItemNameSearch(mixed $query, ?string $q): void
    {
        $needle = trim((string) ($q ?? ''));
        if ($needle === '') {
            return;
        }
        $query->where('name', 'like', '%'.$needle.'%');
    }

    private function uniqueItemSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'item';
        }

        $slug = $base;
        $suffix = 2;
        while (CatalogItemModel::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /**
     * @param  list<\App\Domain\Supporting\Catalog\ValueObject\ProductSize>  $sizes
     */
    private function writeSizes(int $productId, array $sizes): void
    {
        CatalogItemSizeModel::query()->where('product_id', $productId)->delete();

        foreach ($sizes as $size) {
            CatalogItemSizeModel::query()->create([
                'product_id' => $productId,
                'code' => $size->code(),
                'label' => $size->label(),
                'unit' => $size->unit()->value,
                'amount' => $size->amount(),
                'sort_order' => $size->sortOrder(),
                'is_active' => $size->isActive(),
            ]);
        }
    }
}
