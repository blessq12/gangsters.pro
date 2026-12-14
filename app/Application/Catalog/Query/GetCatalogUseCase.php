<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Presenter\FilterTagPresenter;
use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\FilterTag;
use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\SetPrice;
use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Port\CatalogBranchLookupPort;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryEntryRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\FilterTagRepository;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;
use App\Domain\Supporting\Catalog\Repository\ProductFilterTagRepository;
use App\Domain\Supporting\Catalog\Repository\ProductRelationRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Shared\ValueObject\Money;

/**
 * Публичная витрина каталога (Facade).
 * Цены/состав — CAT_*; branch_id — только guard филиала.
 */
final class GetCatalogUseCase
{
    public function __construct(
        private readonly CatalogBranchLookupPort $branches,
        private readonly CategoryRepository $categories,
        private readonly CategoryEntryRepository $entries,
        private readonly SetRepository $sets,
        private readonly SetPriceRepository $setPrices,
        private readonly ItemPriceRepository $itemPrices,
        private readonly CatalogItemRepository $catalogItems,
        private readonly FilterTagRepository $filterTags,
        private readonly ProductFilterTagRepository $productFilterTags,
        private readonly ProductRelationRepository $productRelations,
        private readonly CatalogPresenter $presenter,
        private readonly FilterTagPresenter $filterTagPresenter,
    ) {}

    /**
     * @return array{
     *     filter_tags: list<array{id: int, name: string, sort_order: int}>,
     *     categories: list<array{category: array<string, mixed>, items: list<array<string, mixed>>}>,
     *     accompanying_categories: list<array{category: array<string, mixed>, items: list<array<string, mixed>>}>,
     *     complement_products: list<array<string, mixed>>
     * }
     */
    public function execute(int $branchId): array
    {
        $this->branches->assertBranchActive($branchId);

        $pricesByProductId = $this->indexPrices($this->itemPrices->listAll());
        $offerBySetId = $this->indexSetPrices($this->setPrices->listAll());

        $menuCategories = [];
        $accompanying = [];
        $complementProducts = [];

        foreach ($this->categories->listOnVitrine() as $category) {
            $node = $this->buildCategoryNode($category, $pricesByProductId, $offerBySetId);
            if ($node['items'] === []) {
                continue;
            }

            foreach ($node['items'] as $item) {
                $productId = $this->productIdOf($item);
                if ($productId !== null && ! empty($item['is_complement'])) {
                    $complementProducts[$productId] ??= $item;
                }
            }

            if ($this->allProductsMatch($node['items'], static fn (array $item): bool => ! empty($item['is_complement']) || ! empty($item['is_gift']))) {
                continue;
            }
            $isAccompanying = $this->allProductsMatch(
                $node['items'],
                static fn (array $item): bool => ! empty($item['is_accompanying']),
            );
            $node['category']['is_accompanying'] = $isAccompanying;
            if ($isAccompanying) {
                $accompanying[] = $node;
            } else {
                $menuCategories[] = $node;
            }
        }

        $productIds = $this->collectProductIds([...$menuCategories, ...$accompanying, [
            'items' => array_values($complementProducts),
        ]]);
        $tagsByProductId = $this->productFilterTags->listTagIdsByProductIds($productIds);
        $relatedByProductId = $this->productRelations->listRelatedIdsByFromProductIds($productIds);
        $this->attachFilterTagIds($menuCategories, $tagsByProductId);
        $this->attachFilterTagIds($accompanying, $tagsByProductId);
        $this->attachRelatedProductIds($menuCategories, $relatedByProductId);
        $this->attachRelatedProductIds($accompanying, $relatedByProductId);
        foreach ($complementProducts as $productId => $item) {
            $complementProducts[$productId]['filter_tag_ids'] = $tagsByProductId[$productId] ?? [];
            $complementProducts[$productId]['related_product_ids'] = $relatedByProductId[$productId] ?? [];
        }

        return [
            'filter_tags' => $this->presentUsedFilterTags($tagsByProductId),
            'categories' => $menuCategories,
            'accompanying_categories' => $accompanying,
            'complement_products' => array_values($complementProducts),
        ];
    }

    /**
     * @param  list<array{items?: list<array<string, mixed>>}>  $nodes
     * @return list<int>
     */
    private function collectProductIds(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            foreach ($node['items'] ?? [] as $item) {
                $productId = $this->productIdOf($item);
                if ($productId !== null) {
                    $ids[$productId] = $productId;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * @param  list<array{items: list<array<string, mixed>>}>  $nodes
     * @param  array<int, list<int>>  $tagsByProductId
     */
    private function attachFilterTagIds(array &$nodes, array $tagsByProductId): void
    {
        foreach ($nodes as &$node) {
            foreach ($node['items'] as &$item) {
                $productId = $this->productIdOf($item);
                if ($productId === null) {
                    continue;
                }
                $item['filter_tag_ids'] = $tagsByProductId[$productId] ?? [];
            }
            unset($item);
        }
        unset($node);
    }

    /**
     * @param  list<array{items: list<array<string, mixed>>}>  $nodes
     * @param  array<int, list<int>>  $relatedByProductId
     */
    private function attachRelatedProductIds(array &$nodes, array $relatedByProductId): void
    {
        foreach ($nodes as &$node) {
            foreach ($node['items'] as &$item) {
                $productId = $this->productIdOf($item);
                if ($productId === null) {
                    continue;
                }
                $item['related_product_ids'] = $relatedByProductId[$productId] ?? [];
            }
            unset($item);
        }
        unset($node);
    }

    /**
     * @param  array<int, list<int>>  $tagsByProductId
     * @return list<array{id: int, name: string, sort_order: int}>
     */
    private function presentUsedFilterTags(array $tagsByProductId): array
    {
        $usedIds = [];
        foreach ($tagsByProductId as $tagIds) {
            foreach ($tagIds as $tagId) {
                $usedIds[(int) $tagId] = (int) $tagId;
            }
        }
        if ($usedIds === []) {
            return [];
        }

        $out = [];
        foreach ($this->filterTags->listAll() as $tag) {
            if (! $tag instanceof FilterTag || ! isset($usedIds[$tag->id()])) {
                continue;
            }
            $out[] = $this->filterTagPresenter->publicTag($tag);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function productIdOf(array $item): ?int
    {
        if (($item['kind'] ?? 'product') !== 'product') {
            return null;
        }

        return (int) ($item['id'] ?? 0) > 0 ? (int) $item['id'] : null;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function allProductsMatch(array $items, callable $predicate): bool
    {
        foreach ($items as $item) {
            if ($this->productIdOf($item) === null) {
                return false;
            }
            if (! $predicate($item)) {
                return false;
            }
        }

        return $items !== [];
    }

    /**
     * @param  array<int, list<ItemPrice>>  $pricesByProductId
     * @param  array<int, SetPrice>  $offerBySetId
     * @return array{category: array<string, mixed>, items: list<array<string, mixed>>}
     */
    private function buildCategoryNode(
        Category $category,
        array $pricesByProductId,
        array $offerBySetId,
    ): array {
        $links = $this->entries->listByCategory($category->id());

        $productIds = [];
        $setIds = [];
        foreach ($links as $link) {
            if ($link->entryKind() === CatalogEntryKind::Set) {
                $setIds[] = $link->entryId();
            } else {
                if (! isset($pricesByProductId[$link->entryId()]) || $pricesByProductId[$link->entryId()] === []) {
                    continue;
                }
                $productIds[] = $link->entryId();
            }
        }

        $productsById = $this->presentActiveProductsByIds($productIds);
        $setsById = $this->indexSets($this->sets->findByIds($setIds));

        $lineProductIds = [];
        foreach ($setsById as $set) {
            foreach ($set->lines() as $line) {
                $lineProductIds[] = $line->productId();
            }
        }
        $lineProductIds = array_values(array_unique($lineProductIds));
        $lineNames = $this->catalogItems->findProductNamesByIds($lineProductIds);
        $lineWeights = $this->findProductWeightsByIds($lineProductIds);

        $items = [];
        foreach ($links as $link) {
            if ($link->entryKind() === CatalogEntryKind::Set) {
                $set = $setsById[$link->entryId()] ?? null;
                $offer = $offerBySetId[$link->entryId()] ?? null;
                if (
                    ! $set instanceof Set
                    || ! $offer instanceof SetPrice
                    || ! $set->isOnVitrine()
                    || $set->lines() === []
                ) {
                    continue;
                }
                $items[] = $this->presentSet($set, $offer, $lineNames, $lineWeights);

                continue;
            }

            $offers = $pricesByProductId[$link->entryId()] ?? [];
            $product = $productsById[$link->entryId()] ?? null;
            if ($offers === [] || $product === null || empty($product['is_on_vitrine'])) {
                continue;
            }
            $sizeGrid = is_array($product['size_grid'] ?? null) ? $product['size_grid'] : [];
            if ($sizeGrid !== []) {
                $sizes = $this->presentSizedOffers($sizeGrid, $offers);
                if ($sizes === []) {
                    continue;
                }
                $product['sizes'] = $sizes;
                $product['price'] = $sizes[0]['price'];
            } else {
                $legacy = null;
                foreach ($offers as $offer) {
                    if ($offer->sizeCode() === null) {
                        $legacy = $offer;
                        break;
                    }
                }
                if ($legacy === null) {
                    continue;
                }
                $product['sizes'] = [];
                $product['price'] = [
                    'amount' => intdiv($legacy->priceKopecks(), 100),
                    'currency' => Money::CURRENCY,
                ];
            }
            $items[] = $product;
        }

        return [
            'category' => [
                'id' => $category->id(),
                'name' => $category->name(),
                'sort_order' => $category->sortOrder(),
                'is_on_vitrine' => $category->isOnVitrine(),
                'is_accompanying' => false,
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function presentActiveProductsByIds(array $ids): array
    {
        $indexed = [];
        foreach ($this->catalogItems->findActiveProductsByIds($ids) as $product) {
            if (! $product instanceof Product || ! $product->flags()->isOnVitrine()) {
                continue;
            }
            $indexed[$product->id()] = $this->presenter->product($product);
        }

        return $indexed;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int|null>
     */
    private function findProductWeightsByIds(array $ids): array
    {
        $weights = [];
        foreach ($this->catalogItems->findActiveProductsByIds($ids) as $product) {
            if (! $product instanceof Product) {
                continue;
            }
            $weights[$product->id()] = $product->weight();
        }

        return $weights;
    }

    /**
     * @param  array<int, string>  $lineNames
     * @param  array<int, int|null>  $lineWeights
     * @return array<string, mixed>
     */
    private function presentSet(
        Set $set,
        SetPrice $offer,
        array $lineNames,
        array $lineWeights,
    ): array {
        $composition = [];
        foreach ($set->lines() as $line) {
            $composition[] = [
                'product_id' => $line->productId(),
                'name' => $lineNames[$line->productId()] ?? '',
                'quantity' => $line->quantity(),
                'weight' => $lineWeights[$line->productId()] ?? null,
                'size_code' => $line->sizeCode(),
            ];
        }

        return [
            'id' => $set->id(),
            'kind' => 'set',
            'name' => $set->name(),
            'description' => $set->description(),
            'is_on_vitrine' => $set->isOnVitrine(),
            'composition' => $composition,
            'lines' => $composition,
            'price' => [
                'amount' => intdiv($offer->priceKopecks(), 100),
                'currency' => Money::CURRENCY,
            ],
        ];
    }

    /**
     * @param  list<ItemPrice>  $items
     * @return array<int, list<ItemPrice>>
     */
    private function indexPrices(array $items): array
    {
        $indexed = [];
        foreach ($items as $item) {
            $indexed[$item->productId()][] = $item;
        }

        return $indexed;
    }

    /**
     * @param  list<array{code: string, label: string, unit: string, amount: float|null, sort_order: int, is_active: bool}>  $sizeGrid
     * @param  list<ItemPrice>  $offers
     * @return list<array{code: string, label: string, unit: string, amount: float|null, price: array{amount: int, currency: string}}>
     */
    private function presentSizedOffers(array $sizeGrid, array $offers): array
    {
        $offerByCode = [];
        foreach ($offers as $offer) {
            if ($offer->sizeCode() !== null) {
                $offerByCode[$offer->sizeCode()] = $offer;
            }
        }

        $sizes = [];
        foreach ($sizeGrid as $size) {
            if (! (bool) ($size['is_active'] ?? true)) {
                continue;
            }
            $code = (string) ($size['code'] ?? '');
            $offer = $offerByCode[$code] ?? null;
            if ($offer === null) {
                continue;
            }
            $sizes[] = [
                'code' => $code,
                'label' => (string) ($size['label'] ?? $code),
                'unit' => (string) ($size['unit'] ?? ''),
                'amount' => $size['amount'] ?? null,
                'price' => [
                    'amount' => intdiv($offer->priceKopecks(), 100),
                    'currency' => Money::CURRENCY,
                ],
            ];
        }

        return $sizes;
    }

    /**
     * @param  list<SetPrice>  $offers
     * @return array<int, SetPrice>
     */
    private function indexSetPrices(array $offers): array
    {
        $indexed = [];
        foreach ($offers as $offer) {
            $indexed[$offer->setId()] = $offer;
        }

        return $indexed;
    }

    /**
     * @param  list<Set>  $sets
     * @return array<int, Set>
     */
    private function indexSets(array $sets): array
    {
        $indexed = [];
        foreach ($sets as $set) {
            $indexed[$set->id()] = $set;
        }

        return $indexed;
    }
}
