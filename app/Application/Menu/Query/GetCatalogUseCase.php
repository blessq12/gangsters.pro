<?php

namespace App\Application\Menu\Query;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Catalog\SystemTagCodes;
use App\Domain\Supporting\Menu\Entity\BranchCategoryEntry;
use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Entity\BranchMenuItem;
use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Port\MenuCatalogLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchCategoryEntryRepository;
use App\Domain\Supporting\Menu\Repository\BranchCategoryPlacementRepository;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Domain\Supporting\Menu\Repository\BranchMenuRepository;
use App\Domain\Supporting\Menu\Repository\BranchSetOfferRepository;
use App\Shared\ValueObject\Money;

/**
 * Публичное меню филиала.
 * Catalog: Category/Tag/Set (+состав). Menu: placement/entries/offers/tag assigns + product prices.
 * Вид узла (обычный / сопутствующий / только пулы офферов) — из системных тегов товаров узла.
 */
final class GetCatalogUseCase
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly CategoryRepository $categories,
        private readonly TagRepository $tags,
        private readonly SetRepository $sets,
        private readonly BranchCategoryPlacementRepository $placements,
        private readonly BranchCategoryEntryRepository $entries,
        private readonly BranchSetOfferRepository $setOffers,
        private readonly BranchEntryTagRepository $entryTags,
        private readonly BranchMenuRepository $menu,
        private readonly MenuCatalogLookupPort $catalog,
        private readonly ProductTagRepository $productTags,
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

        $menuByProductId = $this->indexMenu($this->menu->listAvailableByBranch($branchId));
        $tagById = $this->indexTags($this->tags->listActive());
        $categoryById = $this->indexCategories($this->categories->listActive());
        $offerBySetId = $this->indexOffers($this->setOffers->listAvailableByBranch($branchId));

        $menuCategories = [];
        $accompanying = [];
        $complementProducts = [];

        foreach ($this->placements->listIncludedByBranch($branchId) as $placement) {
            $category = $categoryById[$placement->categoryId()] ?? null;
            if (! $category instanceof Category) {
                continue;
            }

            $node = $this->buildCategoryNode(
                $branchId,
                $category,
                $placement,
                $tagById,
                $menuByProductId,
                $offerBySetId,
            );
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
     * Узел целиком из товаров, у каждого из которых есть хотя бы один из $tagCodes.
     *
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
     * @param  array<int, Tag>  $tagById
     * @param  array<int, list<BranchMenuItem>>  $menuByProductId
     * @param  array<int, BranchSetOffer>  $offerBySetId
     * @return array{category: array<string, mixed>, items: list<array<string, mixed>>}
     */
    private function buildCategoryNode(
        int $branchId,
        Category $category,
        BranchCategoryPlacement $placement,
        array $tagById,
        array $menuByProductId,
        array $offerBySetId,
    ): array {
        $links = $this->entries->listByBranchAndCategory($branchId, $category->id());

        $productIds = [];
        $setIds = [];
        foreach ($links as $link) {
            if ($link->entryKind() === BranchMenuEntryKind::Set) {
                $setIds[] = $link->entryId();
            } else {
                if (! isset($menuByProductId[$link->entryId()]) || $menuByProductId[$link->entryId()] === []) {
                    continue;
                }
                $productIds[] = $link->entryId();
            }
        }

        $productsById = $this->catalog->presentActiveProductsByIds($productIds);
        $setsById = $this->indexSets($this->sets->findByIds($setIds));

        $productTagIds = $this->entryTags->findTagIdsForEntries($branchId, BranchMenuEntryKind::Product, $productIds);
        $setTagIds = $this->entryTags->findTagIdsForEntries($branchId, BranchMenuEntryKind::Set, $setIds);

        $lineProductIds = [];
        foreach ($setsById as $set) {
            foreach ($set->lines() as $line) {
                $lineProductIds[] = $line->productId();
            }
        }
        $lineProductIds = array_values(array_unique($lineProductIds));
        $lineNames = $this->catalog->findProductNamesByIds($lineProductIds);
        $lineWeights = $this->catalog->findProductWeightsByIds($lineProductIds);

        $items = [];
        foreach ($links as $link) {
            if ($link->entryKind() === BranchMenuEntryKind::Set) {
                $set = $setsById[$link->entryId()] ?? null;
                $offer = $offerBySetId[$link->entryId()] ?? null;
                if (
                    ! $set instanceof Set
                    || ! $offer instanceof BranchSetOffer
                    || ! $set->isActive()
                    || $set->lines() === []
                    || ! $offer->isAvailable()
                ) {
                    continue;
                }
                $tags = $this->resolveTags($setTagIds[$set->id()] ?? [], $tagById);
                $items[] = $this->presentSet($set, $offer, $tags, $lineNames, $lineWeights);

                continue;
            }

            $offers = $menuByProductId[$link->entryId()] ?? [];
            $product = $productsById[$link->entryId()] ?? null;
            if ($offers === [] || $product === null) {
                continue;
            }
            $tags = $this->resolveTags($productTagIds[$link->entryId()] ?? [], $tagById);
            $product['tags'] = $tags;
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
                'sort_order' => $placement->sortOrder(),
                'is_active' => $placement->isIncluded() && $category->isActive(),
                'is_accompanying' => false,
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  list<array{code: string, label: string, color: string}>  $tags
     * @param  array<int, string>  $lineNames
     * @param  array<int, int|null>  $lineWeights
     * @return array<string, mixed>
     */
    private function presentSet(
        Set $set,
        BranchSetOffer $offer,
        array $tags,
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
            'tags' => $tags,
            'composition' => $composition,
            'lines' => $composition,
            'price' => [
                'amount' => intdiv($offer->priceKopecks(), 100),
                'currency' => Money::CURRENCY,
            ],
        ];
    }

    /**
     * @param  list<int>  $tagIds
     * @param  array<int, Tag>  $tagById
     * @return list<array{code: string, label: string, color: string}>
     */
    private function resolveTags(array $tagIds, array $tagById): array
    {
        $tags = [];
        foreach ($tagIds as $tagId) {
            $tag = $tagById[$tagId] ?? null;
            if ($tag === null || ! $tag->isActive()) {
                continue;
            }
            $tags[] = [
                'code' => $tag->code(),
                'label' => $tag->label(),
                'color' => $tag->color(),
            ];
        }

        return $tags;
    }

    /**
     * @param  list<BranchMenuItem>  $items
     * @return array<int, list<BranchMenuItem>>
     */
    private function indexMenu(array $items): array
    {
        $indexed = [];
        foreach ($items as $item) {
            $indexed[$item->catalogItemId()][] = $item;
        }

        return $indexed;
    }

    /**
     * @param  list<array{code: string, label: string, unit: string, amount: float|null, sort_order: int, is_active: bool}>  $sizeGrid
     * @param  list<BranchMenuItem>  $offers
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
     * @param  list<Tag>  $tags
     * @return array<int, Tag>
     */
    private function indexTags(array $tags): array
    {
        $indexed = [];
        foreach ($tags as $tag) {
            $indexed[$tag->id()] = $tag;
        }

        return $indexed;
    }

    /**
     * @param  list<Category>  $categories
     * @return array<int, Category>
     */
    private function indexCategories(array $categories): array
    {
        $indexed = [];
        foreach ($categories as $category) {
            $indexed[$category->id()] = $category;
        }

        return $indexed;
    }

    /**
     * @param  list<BranchSetOffer>  $offers
     * @return array<int, BranchSetOffer>
     */
    private function indexOffers(array $offers): array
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
