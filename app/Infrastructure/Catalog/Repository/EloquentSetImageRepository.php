<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Repository\SetImageRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\ValueObject\ProductImage;
use App\Infrastructure\Catalog\Model\SetImageModel;
use App\Infrastructure\Catalog\Support\CatalogStoredImagePath;

final class EloquentSetImageRepository implements SetImageRepository
{
    public function __construct(
        private readonly SetRepository $sets,
    ) {}

    public function listBySetId(int $setId): array
    {
        return SetImageModel::query()
            ->where('set_id', $setId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SetImageModel $row): array => $this->imageRowPayload($row))
            ->values()
            ->all();
    }

    public function findPrimaryImagesBySetIds(array $setIds): array
    {
        $normalized = [];
        foreach ($setIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }
        $setIds = array_values($normalized);
        if ($setIds === []) {
            return [];
        }

        $rows = SetImageModel::query()
            ->whereIn('set_id', $setIds)
            ->orderBy('set_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            if (! $row instanceof SetImageModel) {
                continue;
            }
            $setId = (int) $row->set_id;
            if (isset($result[$setId])) {
                continue;
            }
            $presented = $this->imageRowPayload($row);
            if ($presented['path'] === '') {
                continue;
            }
            $result[$setId] = [
                'path' => $presented['path'],
                'focus_x' => $presented['focus_x'],
                'focus_y' => $presented['focus_y'],
            ];
        }

        return $result;
    }

    public function add(int $setId, string $path, ?float $focusX = null, ?float $focusY = null): array
    {
        $this->requireSet($setId);
        $normalized = CatalogStoredImagePath::normalize($path);
        if ($normalized === null) {
            throw new \InvalidArgumentException('Некорректный путь изображения.');
        }
        $probe = new ProductImage($normalized, 0, $focusX, $focusY);
        $maxSort = (int) SetImageModel::query()->where('set_id', $setId)->max('sort_order');
        [$rawX, $rawY] = $probe->rawFocusPair();
        $focus = null;
        if ($rawX !== null && $rawY !== null) {
            $focus = ['x' => $rawX, 'y' => $rawY];
        }
        $row = SetImageModel::query()->create([
            'set_id' => $setId,
            'disk' => 'public',
            'path' => $normalized,
            'sort_order' => $maxSort + 1,
            'focus' => $focus,
        ]);

        return $this->imageRowPayload($row);
    }

    public function update(
        int $setId,
        int $imageId,
        ?float $focusX = null,
        ?float $focusY = null,
        ?int $sortOrder = null,
    ): array {
        $row = SetImageModel::query()
            ->where('set_id', $setId)
            ->whereKey($imageId)
            ->first();
        if (! $row instanceof SetImageModel) {
            throw new \InvalidArgumentException('Изображение набора не найдено.');
        }
        if ($focusX !== null || $focusY !== null) {
            $probe = new ProductImage((string) $row->path, (int) $row->sort_order, $focusX, $focusY);
            [$rawX, $rawY] = $probe->rawFocusPair();
            $row->focus = $rawX !== null && $rawY !== null ? ['x' => $rawX, 'y' => $rawY] : null;
        }
        if ($sortOrder !== null) {
            $row->sort_order = max(0, $sortOrder);
        }
        $row->save();

        return $this->imageRowPayload($row);
    }

    public function delete(int $setId, int $imageId): void
    {
        SetImageModel::query()
            ->where('set_id', $setId)
            ->whereKey($imageId)
            ->delete();
    }

    private function requireSet(int $setId): void
    {
        if ($this->sets->findById($setId) === null) {
            throw new \InvalidArgumentException('Набор не найден.');
        }
    }

    /**
     * @return array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    private function imageRowPayload(SetImageModel $row): array
    {
        $focus = is_array($row->focus) ? $row->focus : [];

        return [
            'id' => (int) $row->id,
            'path' => (string) $row->path,
            'sort_order' => (int) $row->sort_order,
            'focus_x' => isset($focus['x']) ? (float) $focus['x'] : null,
            'focus_y' => isset($focus['y']) ? (float) $focus['y'] : null,
        ];
    }
}
