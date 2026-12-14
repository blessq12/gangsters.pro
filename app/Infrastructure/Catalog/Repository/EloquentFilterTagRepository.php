<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\FilterTag;
use App\Domain\Supporting\Catalog\Repository\FilterTagRepository;
use App\Infrastructure\Catalog\Mapper\FilterTagMapper;
use App\Infrastructure\Catalog\Model\FilterTagModel;

final class EloquentFilterTagRepository implements FilterTagRepository
{
    public function __construct(
        private readonly FilterTagMapper $mapper,
    ) {}

    public function findById(int $id): ?FilterTag
    {
        $row = FilterTagModel::query()->find($id);

        return $row instanceof FilterTagModel ? $this->mapper->toDomain($row) : null;
    }

    public function listAll(): array
    {
        return FilterTagModel::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (FilterTagModel $row): FilterTag => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function listActive(): array
    {
        return FilterTagModel::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (FilterTagModel $row): FilterTag => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function findByNameIgnoreCase(string $name, ?int $exceptId = null): ?FilterTag
    {
        $query = FilterTagModel::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))]);
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }
        $row = $query->first();

        return $row instanceof FilterTagModel ? $this->mapper->toDomain($row) : null;
    }

    public function save(FilterTag $tag): void
    {
        if (! $tag->hasId()) {
            $row = new FilterTagModel;
            $row->fill($this->mapper->toPersistence($tag));
            $row->save();
            $tag->assignId((int) $row->id);

            return;
        }

        $row = FilterTagModel::query()->find($tag->id());
        if (! $row instanceof FilterTagModel) {
            throw new \InvalidArgumentException('Тег не найден.');
        }
        $row->fill($this->mapper->toPersistence($tag));
        $row->save();
    }

    public function delete(int $id): void
    {
        FilterTagModel::query()->whereKey($id)->delete();
    }
}
