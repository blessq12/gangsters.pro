<?php

namespace App\Application\Catalog\Command;

use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\TagRepository;

final class ToggleProductTagUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $products,
        private readonly TagRepository $tags,
        private readonly ProductTagRepository $productTags,
    ) {}

    /**
     * @return array{product_id: int, tag_id: int, enabled: bool, tag_ids: list<int>}
     */
    public function execute(int $productId, int $tagId, bool $enabled): array
    {
        if ($this->products->findProductById($productId) === null) {
            throw new \InvalidArgumentException('Товар не найден.');
        }
        if ($this->tags->findById($tagId) === null) {
            throw new \InvalidArgumentException('Тег не найден.');
        }

        $current = $this->productTags->findTagIdsByProductId($productId);
        $set = array_fill_keys($current, true);
        if ($enabled) {
            $set[$tagId] = true;
        } else {
            unset($set[$tagId]);
        }
        $next = array_map(static fn ($id): int => (int) $id, array_keys($set));
        sort($next);
        $this->productTags->replaceForProduct($productId, $next);

        return [
            'product_id' => $productId,
            'tag_id' => $tagId,
            'enabled' => $enabled,
            'tag_ids' => $this->productTags->findTagIdsByProductId($productId),
        ];
    }
}
