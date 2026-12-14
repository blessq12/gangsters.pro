<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Category;

interface CategoryRepository
{
    public function findById(int $id): ?Category;

    /**
     * @return list<Category>
     */
    public function listAll(): array;

    /**
     * Categories on the storefront (is_on_vitrine = true).
     *
     * @return list<Category>
     */
    public function listOnVitrine(): array;

    public function save(Category $category): void;

    public function delete(int $id): void;
}
