<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\Service\CategoryEntriesValidator;
use App\Domain\Supporting\Catalog\Entity\CategoryEntry;
use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Repository\CategoryEntryRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;

final class ReplaceCategoryEntriesUseCase
{
    public function __construct(
        private readonly CategoryRepository $categories,
        private readonly CategoryEntryRepository $entries,
        private readonly CategoryEntriesValidator $validator,
    ) {}

    /**
     * @param  list<array{entry_kind: string, entry_id: int, sort_order?: int}>  $items
     * @return array{items: list<array{entry_kind: string, entry_id: int, sort_order: int}>}
     */
    public function execute(int $categoryId, array $items): array
    {
        if ($this->categories->findById($categoryId) === null) {
            throw new \InvalidArgumentException('Категория не найдена.');
        }

        $normalized = [];
        foreach (array_values($items) as $index => $item) {
            $normalized[] = [
                'entry_kind' => (string) $item['entry_kind'],
                'entry_id' => (int) $item['entry_id'],
                'sort_order' => isset($item['sort_order']) ? (int) $item['sort_order'] : $index,
            ];
        }
        $this->validator->assertValid($normalized);

        $entries = [];
        foreach ($normalized as $row) {
            $entries[] = new CategoryEntry(
                categoryId: $categoryId,
                entryKind: CatalogEntryKind::from($row['entry_kind']),
                entryId: $row['entry_id'],
                sortOrder: $row['sort_order'],
            );
        }
        $this->entries->replaceForCategory($categoryId, $entries);

        return [
            'items' => array_map(
                static fn (CategoryEntry $entry): array => [
                    'entry_kind' => $entry->entryKind()->value,
                    'entry_id' => $entry->entryId(),
                    'sort_order' => $entry->sortOrder(),
                ],
                $this->entries->listByCategory($categoryId),
            ),
        ];
    }
}
