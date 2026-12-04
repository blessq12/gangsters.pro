<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Tag;

interface TagRepository
{
    public function findById(int $id): ?Tag;

    public function findByCode(string $code): ?Tag;

    /**
     * @return list<Tag>
     */
    public function listAll(): array;

    /**
     * @return list<Tag>
     */
    public function listActive(): array;

    public function save(Tag $tag): void;

    public function delete(int $id): void;
}
