<?php

namespace App\Infrastructure\Catalog\Repository;

use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use App\Infrastructure\Catalog\Mapper\SetMapper;
use App\Infrastructure\Catalog\Model\SetLineModel;
use App\Infrastructure\Catalog\Model\SetModel;
use Illuminate\Support\Facades\DB;

final class EloquentSetRepository implements SetRepository
{
    public function __construct(
        private readonly SetMapper $mapper,
    ) {}

    public function findById(int $id): ?Set
    {
        $row = SetModel::query()->with('lines')->find($id);

        return $row instanceof SetModel ? $this->mapper->toDomain($row) : null;
    }

    public function findBySlug(string $slug): ?Set
    {
        $row = SetModel::query()->with('lines')->where('slug', trim($slug))->first();

        return $row instanceof SetModel ? $this->mapper->toDomain($row) : null;
    }

    public function findByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            return [];
        }

        $rows = SetModel::query()
            ->with('lines')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);
            if ($row instanceof SetModel) {
                $out[] = $this->mapper->toDomain($row);
            }
        }

        return $out;
    }

    public function listAll(): array
    {
        return SetModel::query()
            ->with('lines')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (SetModel $row): Set => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function listActive(): array
    {
        return SetModel::query()
            ->with('lines')
            ->where('status', SetStatus::Active->value)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (SetModel $row): Set => $this->mapper->toDomain($row))
            ->values()
            ->all();
    }

    public function save(Set $set): void
    {
        DB::transaction(function () use ($set): void {
            if (! $set->hasId()) {
                $existing = SetModel::query()->where('slug', $set->slug())->first();
                if ($existing instanceof SetModel) {
                    throw new \InvalidArgumentException('Набор с таким slug уже есть.');
                }

                $row = new SetModel;
                $row->fill($this->mapper->toPersistence($set));
                $row->save();
                $set->assignId((int) $row->id);
                $this->writeLines((int) $row->id, $set->lines());

                return;
            }

            $row = SetModel::query()->find($set->id());
            if (! $row instanceof SetModel) {
                throw new \InvalidArgumentException('Набор не найден.');
            }

            $slugTaken = SetModel::query()
                ->where('slug', $set->slug())
                ->where('id', '!=', $set->id())
                ->exists();
            if ($slugTaken) {
                throw new \InvalidArgumentException('Набор с таким slug уже есть.');
            }

            $row->fill($this->mapper->toPersistence($set));
            $row->save();
            $this->writeLines((int) $row->id, $set->lines());
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            SetLineModel::query()->where('set_id', $id)->delete();
            SetModel::query()->whereKey($id)->delete();
        });
    }

    /**
     * @param  list<SetLine>  $lines
     */
    private function writeLines(int $setId, array $lines): void
    {
        SetLineModel::query()->where('set_id', $setId)->delete();

        foreach ($lines as $line) {
            SetLineModel::query()->create([
                'set_id' => $setId,
                'product_id' => $line->productId(),
                'size_code' => $line->sizeCode(),
                'quantity' => $line->quantity(),
            ]);
        }
    }
}
