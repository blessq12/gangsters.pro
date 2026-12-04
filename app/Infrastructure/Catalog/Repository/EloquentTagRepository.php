<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Infrastructure\Catalog\Mapper\TagMapper;
use App\Infrastructure\Catalog\Model\TagModel;

final class EloquentTagRepository implements TagRepository
{
    public function __construct(
        private readonly TagMapper $mapper,
    ) {}

    public function findById(int $id): ?Tag
    {
        $row = TagModel::query()->find($id);

        return $row instanceof TagModel ? $this->mapper->toDomain($row) : null;
    }

    public function findByCode(string $code): ?Tag
    {
        $row = TagModel::query()->where('code', trim($code))->first();

        return $row instanceof TagModel ? $this->mapper->toDomain($row) : null;
    }

    public function listAll(): array
    {
        return TagModel::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (TagModel $row): Tag => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function listActive(): array
    {
        return TagModel::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (TagModel $row): Tag => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function save(Tag $tag): void
    {
        if (! $tag->hasId()) {
            $existing = TagModel::query()->where('code', $tag->code())->first();
            if ($existing instanceof TagModel) {
                throw new \InvalidArgumentException('Тег с таким code уже есть.');
            }

            $row = new TagModel;
            $row->fill($this->mapper->toPersistence($tag));
            $row->save();
            $tag->assignId((int) $row->id);

            return;
        }

        $row = TagModel::query()->find($tag->id());
        if (! $row instanceof TagModel) {
            throw new \InvalidArgumentException('Тег не найден.');
        }

        $codeTaken = TagModel::query()
            ->where('code', $tag->code())
            ->where('id', '!=', $tag->id())
            ->exists();
        if ($codeTaken) {
            throw new \InvalidArgumentException('Тег с таким code уже есть.');
        }

        $row->fill($this->mapper->toPersistence($tag));
        $row->save();
    }

    public function delete(int $id): void
    {
        TagModel::query()->whereKey($id)->delete();
    }
}
