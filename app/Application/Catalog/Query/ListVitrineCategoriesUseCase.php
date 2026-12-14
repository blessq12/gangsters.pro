<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Repository\CategoryEntryRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;

/**
 * Категории с составом для админ-витрины (все, не только on_vitrine).
 */
final class ListVitrineCategoriesUseCase
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly CategoryEntryRepository $entries,
        private readonly CatalogReferencePresenter $presenter,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function execute(): array
    {
        $items = [];
        foreach ($this->categories->listAll() as $category) {
            $row = $this->presenter->category($category);
            $row['items'] = array_map(
                static fn ($entry): array => [
                    'entry_kind' => $entry->entryKind()->value,
                    'entry_id' => $entry->entryId(),
                    'sort_order' => $entry->sortOrder(),
                ],
                $this->entries->listByCategory($category->id()),
            );
            $items[] = $row;
        }

        return ['items' => $items];
    }
}
