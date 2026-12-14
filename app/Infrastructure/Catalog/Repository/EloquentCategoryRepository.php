<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Infrastructure\Catalog\Mapper\CategoryMapper;
use App\Infrastructure\Catalog\Model\CategoryModel;

final class EloquentCategoryRepository implements CategoryRepository
{
    public function __construct(
        private readonly CategoryMapper $mapper,
    ) {}

    public function findById(int $id): ?Category
    {
        $row = CategoryModel::query()->find($id);

        return $row instanceof CategoryModel ? $this->mapper->toDomain($row) : null;
    }

    public function findBySlug(string $slug): ?Category
    {
        $row = CategoryModel::query()->where('slug', trim($slug))->first();

        return $row instanceof CategoryModel ? $this->mapper->toDomain($row) : null;
    }

    public function listAll(): array
    {
        return CategoryModel::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CategoryModel $row): Category => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function listActive(): array
    {
        return CategoryModel::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CategoryModel $row): Category => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function listOnVitrine(): array
    {
        return CategoryModel::query()
            ->where('is_active', true)
            ->where('is_on_vitrine', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CategoryModel $row): Category => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function save(Category $category): void
    {
        if (! $category->hasId()) {
            $existing = CategoryModel::query()->where('slug', $category->slug())->first();
            if ($existing instanceof CategoryModel) {
                throw new \InvalidArgumentException('Категория с таким slug уже есть.');
            }

            $row = new CategoryModel;
            $row->fill($this->mapper->toPersistence($category));
            $row->save();
            $category->assignId((int) $row->id);

            return;
        }

        $row = CategoryModel::query()->find($category->id());
        if (! $row instanceof CategoryModel) {
            throw new \InvalidArgumentException('Категория не найдена.');
        }

        $slugTaken = CategoryModel::query()
            ->where('slug', $category->slug())
            ->where('id', '!=', $category->id())
            ->exists();
        if ($slugTaken) {
            throw new \InvalidArgumentException('Категория с таким slug уже есть.');
        }

        $row->fill($this->mapper->toPersistence($category));
        $row->save();
    }

    public function delete(int $id): void
    {
        CategoryModel::query()->whereKey($id)->delete();
    }
}
