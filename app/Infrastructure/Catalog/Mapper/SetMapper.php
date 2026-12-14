<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use App\Infrastructure\Catalog\Model\SetLineModel;
use App\Infrastructure\Catalog\Model\SetModel;

final class SetMapper
{
    public function toDomain(SetModel $row): Set
    {
        $lines = [];
        foreach ($row->lines as $line) {
            if (! $line instanceof SetLineModel) {
                continue;
            }
            $sizeCode = $line->size_code !== null ? trim((string) $line->size_code) : null;
            $lines[] = new SetLine(
                (int) $line->product_id,
                (int) $line->quantity,
                $sizeCode !== '' ? $sizeCode : null,
            );
        }

        return Set::restore(
            id: (int) $row->id,
            name: (string) $row->name,
            slug: (string) $row->slug,
            description: $row->description !== null ? (string) $row->description : null,
            status: SetStatus::from((string) $row->status),
            lines: $lines,
            isOnVitrine: (bool) ($row->is_on_vitrine ?? false),
        );
    }

    /**
     * @return array{
     *   name: string,
     *   slug: string,
     *   description: string|null,
     *   status: string,
     *   is_on_vitrine: bool
     * }
     */
    public function toPersistence(Set $set): array
    {
        return [
            'name' => $set->name(),
            'slug' => $set->slug(),
            'description' => $set->description(),
            'status' => $set->status()->value,
            'is_on_vitrine' => $set->isOnVitrine(),
        ];
    }
}
