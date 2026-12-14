<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;

final class ReorderCategoriesUseCase
{
    public function __construct(
        private readonly CategoryRepository $categories,
    ) {}

    /**
     * @param  list<int>  $ids
     * @return array{ids: list<int>}
     */
    public function execute(array $ids): array
    {
        $order = 0;
        foreach ($ids as $rawId) {
            $id = (int) $rawId;
            $existing = $this->categories->findById($id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Категория не найдена: '.$id.'.');
            }
            $category = Category::restore(
                id: $existing->id(),
                name: $existing->name(),
                slug: $existing->slug(),
                isActive: $existing->isActive(),
                sortOrder: $order,
                isOnVitrine: $existing->isOnVitrine(),
            );
            $this->categories->save($category);
            $order++;
        }

        return ['ids' => array_map(static fn ($id): int => (int) $id, $ids)];
    }
}
