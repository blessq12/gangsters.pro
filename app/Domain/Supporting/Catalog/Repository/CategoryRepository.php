<?php

namespace App\Domain\Supporting\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Category;

interface CategoryRepository
{
    public function findById(int $id): ?Category;

    public function findBySlug(string $slug): ?Category;

    /**
     * @return list<Category>
     */
    public function listAll(): array;

    /**
     * @return list<Category>
     */
    public function listActive(): array;

    /**
     * Активные категории на витрине (is_active && is_on_vitrine).
     *
     * @return list<Category>
     */
    public function listOnVitrine(): array;

    public function save(Category $category): void;

    public function delete(int $id): void;
}
