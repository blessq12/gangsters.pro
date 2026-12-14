<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Repository\ProductFilterTagRepository;

final class ReplaceProductFilterTagsUseCase
{
    public function __construct(
        private readonly ProductFilterTagRepository $productTags,
    ) {}

    /**
     * @param  list<int>  $filterTagIds
     * @return array{filter_tag_ids: list<int>}
     */
    public function execute(int $productId, array $filterTagIds): array
    {
        $ids = array_values(array_map(static fn ($id): int => (int) $id, $filterTagIds));
        $this->productTags->replaceForProduct($productId, $ids);

        return ['filter_tag_ids' => $this->productTags->listTagIdsByProductId($productId)];
    }
}
