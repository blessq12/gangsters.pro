<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\FilterTag;

interface FilterTagRepository
{
    public function findById(int $id): ?FilterTag;

    /**
     * @return list<FilterTag>
     */
    public function listAll(): array;

    /**
     * @return list<FilterTag>
     */
    public function listActive(): array;

    public function findByNameIgnoreCase(string $name, ?int $exceptId = null): ?FilterTag;

    public function save(FilterTag $tag): void;

    public function delete(int $id): void;
}
