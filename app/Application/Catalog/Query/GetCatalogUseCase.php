<?php

namespace App\Application\Catalog\Query;

use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\SetPrice;
use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Port\CatalogBranchLookupPort;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryEntryRepository;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\ItemPriceRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\SystemTagCodes;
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
        private readonly ProductTagRepository $productTags,
        private readonly CatalogPresenter $presenter,
    ) {}

    /**
     * @return array{
     *     categories: list<array{category: array<string, mixed>, items: list<array<string, mixed>>}>,
     *     accompanying_categories: list<array{category: array<string, mixed>, items: list<array<string, mixed>>}>,
     *     complement_products: list<array<string, mixed>>
     * }
     */
    public function execute(int $branchId): array
    {
        $this->branches->assertBranchActive($branchId);

        $pricesByProductId = $this->indexPrices($this->itemPrices->listAvailable());
        $offerBySetId = $this->indexSetPrices($this->setPrices->listAvailable());

        $menuCategories = [];
        $accompanying = [];
        $complementProducts = [];

        foreach ($this->categories->listOnVitrine() as $category) {
            $node = $this->buildCategoryNode($category, $pricesByProductId, $offerBySetId);
            if ($node['items'] === []) {
                continue;
            }

            $tagsByProductId = $this->productTags->findTagCodesByProductIds($this->productIdsOf($node['items']));
            foreach ($node['items'] as $item) {
                $productId = $this->productIdOf($item);
                if ($productId !== null && $this->hasTag($tagsByProductId, $productId, SystemTagCodes::COMPLEMENT_POOL)) {
                    $complementProducts[$productId] ??= $item;
                }
            }

            if ($this->allProductsTagged($node['items'], $tagsByProductId, [SystemTagCodes::COMPLEMENT_POOL, SystemTagCodes::GIFT_POOL])) {
                continue;
            }
            $isAccompanying = $this->allProductsTagged($node['items'], $tagsByProductId, [SystemTagCodes::ACCOMPANYING_POOL]);
            $node['category']['is_accompanying'] = $isAccompanying;
            if ($isAccompanying) {
                $accompanying[] = $node;
            } else {
                $menuCategories[] = $node;
            }
        }

        return [
            'categories' => $menuCategories,
            'accompanying_categories' => $accompanying,
            'complement_products' => array_values($complementProducts),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<int>
     */
    private function productIdsOf(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $productId = $this->productIdOf($item);
            if ($productId !== null) {
                $ids[] = $productId;
            }
        }

        return $ids;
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
     * @param  array<int, list<string>>  $tagsByProductId
     */
    private function hasTag(array $tagsByProductId, int $productId, string $tagCode): bool
    {
        return in_array($tagCode, $tagsByProductId[$productId] ?? [], true);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, list<string>>  $tagsByProductId
     * @param  list<string>  $tagCodes
     */
    private function allProductsTagged(array $items, array $tagsByProductId, array $tagCodes): bool
    {
        foreach ($items as $item) {
            $productId = $this->productIdOf($item);
            if ($productId === null) {
                return false;
            }
            if (array_intersect($tagCodes, $tagsByProductId[$productId] ?? []) === []) {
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
                    || ! $set->isActive()
                    || $set->lines() === []
                    || ! $offer->isAvailable()
                ) {
                    continue;
                }
                $items[] = $this->presentSet($set, $offer, $lineNames, $lineWeights);

                continue;
            }

            $offers = $pricesByProductId[$link->entryId()] ?? [];
            $product = $productsById[$link->entryId()] ?? null;
            if ($offers === [] || $product === null) {
                continue;
            }
            unset($product['tags']);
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
                'slug' => $category->slug(),
                'sort_order' => $category->sortOrder(),
                'is_active' => $category->isOnVitrine() && $category->isActive(),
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
            if (! $product instanceof Product) {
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
            'slug' => $set->slug(),
            'description' => $set->description(),
            'status' => $set->status()->value,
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
            if ($offer === null || ! $offer->isAvailable()) {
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
