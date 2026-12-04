<?php

namespace App\Application\Order\Checkout;

use App\Domain\Core\Order\Entity\OrderCommercialRules;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderProductTag;
use App\Domain\Core\Order\Policy\OrderFormation;
use App\Domain\Core\Order\Port\OrderBranchCommercialRulesPort;
use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderFormationFacts;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeInterface;

/**
 * Единственная точка Application, которая применяет коммерческие правила оформления.
 * Комплектные/подарки/триггер/горячее — по тегам товара через порт меню своего BC.
 */
class FormOrderCommercialRules
{
    public function __construct(
        private readonly OrderBranchCommercialRulesPort $commercialRules,
        private readonly OrderBranchMenuSnapshotPort $menu,
    ) {}

    /**
     * Загрузка шаблона правил и facts без применения formation (для Order::recalculate).
     *
     * @param  list<OrderLine>  $baseLines
     * @param  array<int, int>  $complementSelections
     * @return array{
     *     rules: OrderCommercialRules,
     *     facts: OrderFormationFacts,
     *     channel: string,
     *     timezone: string,
     *     at: DateTimeInterface
     * }
     */
    public function prepare(
        int $branchId,
        array $baseLines,
        OrderDeliveryInfo $delivery,
        DateTimeInterface $at,
        ?int $giftProductId = null,
        array $complementSelections = [],
    ): array {
        $rules = $this->commercialRules->findByBranch($branchId);
        if ($rules === null) {
            throw new \InvalidArgumentException('Коммерческие правила филиала не найдены.');
        }

        return [
            'rules' => $rules,
            'facts' => $this->factsFor($branchId, $rules, $baseLines, $giftProductId, $complementSelections),
            'channel' => $delivery->isPickup() ? 'pickup' : 'courier',
            'timezone' => (string) config('app.timezone', 'UTC'),
            'at' => $at,
        ];
    }

    /**
     * @param  list<OrderLine>  $baseLines
     * @param  array<int, int>  $complementSelections  productId → желаемое кол-во; пусто = все комплекты по максимуму
     * @return array{
     *     lines: list<OrderLine>,
     *     delivery: OrderDeliveryInfo,
     *     rules: OrderCommercialRules,
     *     facts: OrderFormationFacts
     * }
     */
    public function apply(
        int $branchId,
        array $baseLines,
        OrderDeliveryInfo $delivery,
        DateTimeInterface $at,
        bool $zoneIsRemote,
        ?int $giftProductId = null,
        array $complementSelections = [],
    ): array {
        $prepared = $this->prepare(
            $branchId,
            $baseLines,
            $delivery,
            $at,
            $giftProductId,
            $complementSelections,
        );

        $formed = OrderFormation::apply(
            baseLines: $baseLines,
            delivery: $delivery,
            rules: $prepared['rules'],
            facts: $prepared['facts'],
            channel: $prepared['channel'],
            at: $prepared['at'],
            timezone: $prepared['timezone'],
            zoneIsRemote: $zoneIsRemote,
        );

        return [
            'lines' => $formed['lines'],
            'delivery' => $formed['delivery'],
            'rules' => $prepared['rules'],
            'facts' => $prepared['facts'],
        ];
    }

    /**
     * Комплектные и кандидаты в подарок: теги пулов из правил ∩ доступные в меню филиала.
     *
     * @return array{
     *     complements: list<array{product_id: int, name: string, is_hot: bool}>,
     *     gift_candidates: list<array{product_id: int, name: string, is_hot: bool}>
     * }
     */
    public function commercialCatalog(int $branchId): array
    {
        $rules = $this->commercialRules->findByBranch($branchId);
        if ($rules === null) {
            throw new \InvalidArgumentException('Коммерческие правила филиала не найдены.');
        }

        return $this->buildCommercialCatalog($branchId, $rules);
    }

    /**
     * @return array{
     *     complements: list<array{product_id: int, name: string, is_hot: bool}>,
     *     gift_candidates: list<array{product_id: int, name: string, is_hot: bool}>
     * }
     */
    private function buildCommercialCatalog(int $branchId, OrderCommercialRules $rules): array
    {
        $availableMenu = $this->indexAvailableProducts($branchId);

        $complementIds = $this->menu->listProductIdsByTagCode($rules->complementOfferTag());
        $giftIds = [];
        foreach ($rules->giftOfferTags() as $offerTag) {
            foreach ($this->menu->listProductIdsByTagCode($offerTag) as $productId) {
                $giftIds[$productId] = $productId;
            }
        }
        $giftIds = array_values($giftIds);
        $ids = array_values(array_unique([...$complementIds, ...$giftIds]));
        $products = $ids === [] ? [] : $this->menu->findActiveProductsByIds($ids);

        $complements = [];
        foreach ($complementIds as $catalogItemId) {
            if (! isset($availableMenu[$catalogItemId])) {
                continue;
            }
            $product = $products[$catalogItemId] ?? null;
            if ($product === null) {
                continue;
            }
            $complements[] = [
                'product_id' => $product['id'],
                'name' => $product['name'],
                'is_hot' => self::hasTag($product, OrderProductTag::Hot->value),
            ];
        }

        $giftCandidates = [];
        foreach ($giftIds as $catalogItemId) {
            if (! isset($availableMenu[$catalogItemId])) {
                continue;
            }
            $product = $products[$catalogItemId] ?? null;
            if ($product !== null) {
                $giftCandidates[] = [
                    'product_id' => $product['id'],
                    'name' => $product['name'],
                    'is_hot' => self::hasTag($product, OrderProductTag::Hot->value),
                ];

                continue;
            }
            $names = $this->menu->findProductNamesByIds([$catalogItemId]);
            $name = $names[$catalogItemId] ?? null;
            if ($name !== null && $name !== '') {
                $giftCandidates[] = [
                    'product_id' => $catalogItemId,
                    'name' => $name,
                    'is_hot' => false,
                ];
            }
        }

        return [
            'complements' => $complements,
            'gift_candidates' => $giftCandidates,
        ];
    }

    /**
     * @param  list<OrderLine>  $baseLines
     * @param  array<int, int>  $complementSelections
     */
    private function factsFor(
        int $branchId,
        OrderCommercialRules $rules,
        array $baseLines,
        ?int $giftProductId,
        array $complementSelections,
    ): OrderFormationFacts {
        $availableMenu = $this->indexAvailableProducts($branchId);

        $commercialCatalog = $this->buildCommercialCatalog($branchId, $rules);
        $triggerTag = $rules->complementTriggerTag();

        $setIds = [];
        $productIds = [];
        foreach ($baseLines as $line) {
            if ($line->lineType() === OrderLineType::Set) {
                $setIds[] = $line->productId();
            } else {
                $productIds[$line->productId()] = $line->productId();
            }
        }
        foreach (array_keys($availableMenu) as $menuItemId) {
            $productIds[(int) $menuItemId] = (int) $menuItemId;
        }
        foreach ([...$commercialCatalog['complements'], ...$commercialCatalog['gift_candidates']] as $promoProduct) {
            $productIds[$promoProduct['product_id']] = $promoProduct['product_id'];
        }

        $sets = $setIds === []
            ? []
            : $this->menu->findAvailableSetsByBranchAndIds($branchId, array_values(array_unique($setIds)));

        foreach ($sets as $set) {
            foreach ($set['composition'] ?? [] as $part) {
                $partId = (int) ($part['product_id'] ?? 0);
                if ($partId > 0) {
                    $productIds[$partId] = $partId;
                }
            }
        }

        $products = [];
        if ($productIds !== []) {
            $products = $this->menu->findActiveProductsByIds(array_values($productIds));
        }

        $isTriggerByProductId = [];
        $isHotByProductId = [];
        foreach ($productIds as $id) {
            $product = $products[$id] ?? null;
            $isTriggerByProductId[$id] = $product !== null && self::hasTag($product, $triggerTag);
            $isHotByProductId[$id] = $product !== null && self::hasTag($product, OrderProductTag::Hot->value);
        }
        foreach ([...$commercialCatalog['complements'], ...$commercialCatalog['gift_candidates']] as $promoProduct) {
            $promoId = (int) ($promoProduct['product_id'] ?? 0);
            if ($promoId > 0) {
                $isHotByProductId[$promoId] = (bool) ($promoProduct['is_hot'] ?? false);
            }
        }

        /** @var array<int, int> $rollsPerUnitByLineId */
        $rollsPerUnitByLineId = [];
        foreach ($baseLines as $line) {
            $lineId = $line->productId();
            if ($line->lineType() === OrderLineType::Set) {
                $rolls = 0;
                foreach ($sets[$lineId]['composition'] ?? [] as $part) {
                    $partId = (int) ($part['product_id'] ?? 0);
                    $partQty = max(0, (int) ($part['quantity'] ?? 0));
                    if ($partId > 0 && ($isTriggerByProductId[$partId] ?? false)) {
                        $rolls += $partQty;
                    }
                }
                $rollsPerUnitByLineId[$lineId] = $rolls;

                continue;
            }
            $rollsPerUnitByLineId[$lineId] = ($isTriggerByProductId[$lineId] ?? false) ? 1 : 0;
        }

        $giftCandidates = $commercialCatalog['gift_candidates'];

        $gift = null;
        if ($giftProductId !== null && $giftProductId > 0) {
            foreach ($giftCandidates as $candidate) {
                if ((int) $candidate['product_id'] === $giftProductId) {
                    $gift = $candidate;
                    break;
                }
            }
        }

        return new OrderFormationFacts(
            complements: $commercialCatalog['complements'],
            giftCandidates: $giftCandidates,
            gift: $gift,
            rollsPerUnitByLineId: $rollsPerUnitByLineId,
            complementSelections: $complementSelections,
            isHotByProductId: $isHotByProductId,
        );
    }

    /**
     * @param  array{tags?: list<string>}  $product
     */
    private static function hasTag(array $product, string $tagCode): bool
    {
        return in_array($tagCode, $product['tags'] ?? [], true);
    }

    /**
     * Товар доступен, если есть хотя бы один available offer (любой size_code).
     *
     * @return array<int, array{catalog_item_id: int, is_available: bool, price_kopecks: int, size_code: string|null}>
     */
    private function indexAvailableProducts(int $branchId): array
    {
        $availableMenu = [];
        foreach ($this->menu->listAvailableByBranch($branchId) as $item) {
            $id = (int) $item['catalog_item_id'];
            if (! isset($availableMenu[$id]) || ($item['size_code'] ?? null) === null) {
                $availableMenu[$id] = $item;
            }
        }

        return $availableMenu;
    }
}
