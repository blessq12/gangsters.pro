<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\CategoryEntry;
use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Repository\CategoryEntryRepository;
use App\Infrastructure\Catalog\Mapper\CategoryEntryMapper;
use App\Infrastructure\Catalog\Model\CategoryEntryModel;
use Illuminate\Support\Facades\DB;

final class EloquentCategoryEntryRepository implements CategoryEntryRepository
{
    public function __construct(
        private readonly CategoryEntryMapper $mapper,
    ) {}

    public function listAll(): array
    {
        return CategoryEntryModel::query()
            ->orderBy('category_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CategoryEntryModel $row) => $this->mapper->toDomain($row))
            ->all();
    }

    public function listByCategory(int $categoryId): array
    {
        return CategoryEntryModel::query()
            ->where('category_id', $categoryId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CategoryEntryModel $row) => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function replaceForCategory(int $categoryId, array $entries): void
    {
        DB::transaction(function () use ($categoryId, $entries): void {
            CategoryEntryModel::query()->where('category_id', $categoryId)->delete();
            foreach ($entries as $entry) {
                if (! $entry instanceof CategoryEntry) {
                    continue;
                }
                if ($entry->categoryId() !== $categoryId) {
                    throw new \InvalidArgumentException('category_id позиции не совпадает.');
                }
                CategoryEntryModel::query()->create([
                    'category_id' => $entry->categoryId(),
                    'entry_kind' => $entry->entryKind()->value,
                    'entry_id' => $entry->entryId(),
                    'sort_order' => $entry->sortOrder(),
                ]);
            }
        });
    }

    public function deleteByEntry(CatalogEntryKind $entryKind, int $entryId): void
    {
        CategoryEntryModel::query()
            ->where('entry_kind', $entryKind->value)
            ->where('entry_id', $entryId)
            ->delete();
    }
}
