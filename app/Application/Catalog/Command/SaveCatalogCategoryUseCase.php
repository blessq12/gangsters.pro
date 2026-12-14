<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use Illuminate\Support\Str;

final class SaveCatalogCategoryUseCase
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly CatalogReferencePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        ?int $id,
        string $name,
        ?string $slug,
        int $sortOrder,
        bool $isActive,
        bool $isOnVitrine = false,
    ): array {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Нужно название категории.');
        }

        $slugValue = trim((string) $slug);
        if ($slugValue === '') {
            $slugValue = Str::slug($name);
            if ($slugValue === '') {
                $slugValue = 'category';
            }
        }
        $slugValue = $this->uniqueSlug($slugValue, $id);

        if ($id === null) {
            $category = Category::create($name, $slugValue, $isActive, $sortOrder, $isOnVitrine);
        } else {
            $existing = $this->categories->findById($id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Категория не найдена.');
            }
            $category = Category::restore($id, $name, $slugValue, $isActive, $sortOrder, $isOnVitrine);
        }
        $this->categories->save($category);

        return $this->presenter->category($category);
    }

    private function uniqueSlug(string $slug, ?int $exceptId): string
    {
        $base = $slug;
        $candidate = $base;
        $suffix = 2;
        while (true) {
            $found = $this->categories->findBySlug($candidate);
            if ($found === null || ($exceptId !== null && $found->id() === $exceptId)) {
                return $candidate;
            }
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }
    }
}
