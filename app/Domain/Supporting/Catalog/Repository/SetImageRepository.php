<?php

namespace App\Domain\Supporting\Catalog\Repository;

interface SetImageRepository
{
    /**
     * @return list<array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}>
     */
    public function listBySetId(int $setId): array;

    /**
     * @return array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function add(int $setId, string $path, ?float $focusX = null, ?float $focusY = null): array;

    /**
     * @return array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function update(
        int $setId,
        int $imageId,
        ?float $focusX = null,
        ?float $focusY = null,
        ?int $sortOrder = null,
    ): array;

    public function delete(int $setId, int $imageId): void;
}
