<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Shared\PageParams;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;

final class ListAdminProductsUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly ProductTagRepository $productTags,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int, offset: int, limit: int}
     */
    public function execute(int $offset = 0, int $limit = PageParams::DEFAULT_LIMIT, ?string $q = null): array
    {
        ['offset' => $offset, 'limit' => $limit] = PageParams::normalize($offset, $limit);
        $query = trim((string) ($q ?? ''));
        $needle = $query !== '' ? $query : null;

        $products = $this->items->listProductsPage($offset, $limit, $needle);
        $productIds = array_map(static fn ($product): int => $product->id(), $products);
        $tagsByProduct = $this->productTags->findTagRowsByProductIds($productIds);

        $items = [];
        foreach ($products as $product) {
            $row = $this->presenter->adminProduct($product);
            $tags = $tagsByProduct[$product->id()] ?? [];
            $row['tags'] = $tags;
            $row['tag_ids'] = array_map(static fn (array $tag): int => (int) $tag['id'], $tags);
            $items[] = $row;
        }

        return PageParams::wrap(
            $items,
            $this->items->countProducts($needle),
            $offset,
            $limit,
        );
    }
}
