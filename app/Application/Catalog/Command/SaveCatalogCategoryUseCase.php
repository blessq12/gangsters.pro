<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;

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
        int $sortOrder,
        bool $isActive,
        bool $isOnVitrine = false,
    ): array {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Нужно название категории.');
        }

        if ($id === null) {
            $category = Category::create($name, $isActive, $sortOrder, $isOnVitrine);
        } else {
            $existing = $this->categories->findById($id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Категория не найдена.');
            }
            $category = Category::restore($id, $name, $isActive, $sortOrder, $isOnVitrine);
        }
        $this->categories->save($category);

        return $this->presenter->category($category);
    }
}