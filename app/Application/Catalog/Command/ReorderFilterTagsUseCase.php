<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Entity\FilterTag;
use App\Domain\Supporting\Catalog\Repository\FilterTagRepository;

final class ReorderFilterTagsUseCase
{
    public function __construct(
        private readonly FilterTagRepository $tags,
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
            $existing = $this->tags->findById($id);
            if ($existing === null) {
                throw new \InvalidArgumentException('Тег не найден: '.$id.'.');
            }
            $tag = FilterTag::restore(
                id: $existing->id(),
                name: $existing->name(),
                isActive: $existing->isActive(),
                sortOrder: $order,
            );
            $this->tags->save($tag);
            $order++;
        }

        return ['ids' => array_map(static fn ($id): int => (int) $id, $ids)];
    }
}
