<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Set;

interface SetRepository
{
    public function findById(int $id): ?Set;

    public function findBySlug(string $slug): ?Set;

    /**
     * @param  list<int>  $ids
     * @return list<Set>
     */
    public function findByIds(array $ids): array;

    /**
     * @return list<Set>
     */
    public function listAll(): array;

    /**
     * @return list<Set>
     */
    public function listActive(): array;

    public function save(Set $set): void;

    public function delete(int $id): void;
}
