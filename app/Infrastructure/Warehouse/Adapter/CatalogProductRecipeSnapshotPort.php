<?php

namespace App\Infrastructure\Warehouse\Adapter;

use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\TechCard;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\Repository\TechCardRepository;
use App\Domain\Supporting\Warehouse\Port\ProductRecipeSnapshotPort;
use Illuminate\Support\Facades\Log;

/**
 * ACL: раскрытие техкарт Catalog (+ сеты Catalog) в потребности ингредиентов для Warehouse.
 * TechCard выбирается по (product_id, size_code).
 */
final class CatalogProductRecipeSnapshotPort implements ProductRecipeSnapshotPort
{
    public function __construct(
        private readonly CatalogItemRepository $catalog,
        private readonly TechCardRepository $techCards,
        private readonly SetRepository $sets,
    ) {}

    public function resolveNeeds(int $branchId, array $lines): array
    {
        /** @var array<string, array{ingredient_ref: string, quantity: float, unit: string}> $aggregated */
        $aggregated = [];

        foreach ($lines as $line) {
            $entryId = (int) ($line['entry_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);
            if ($entryId < 1 || $quantity < 1) {
                continue;
            }
            $sizeCode = isset($line['size_code']) ? trim((string) $line['size_code']) : '';
            $sizeCode = $sizeCode !== '' ? $sizeCode : null;

            foreach ($this->needsForEntry($branchId, $entryId, (float) $quantity, $sizeCode) as $need) {
                $key = $need['ingredient_ref'].'|'.$need['unit'];
                if (! isset($aggregated[$key])) {
                    $aggregated[$key] = $need;

                    continue;
                }
                $aggregated[$key]['quantity'] += $need['quantity'];
            }
        }

        return array_values($aggregated);
    }

    /**
     * @return list<array{ingredient_ref: string, quantity: float, unit: string}>
     */
    private function needsForEntry(int $branchId, int $entryId, float $lineQuantity, ?string $sizeCode): array
    {
        $product = $this->catalog->findProductById($entryId);
        if ($product instanceof Product) {
            $resolvedSize = $sizeCode;
            if ($product->hasSizeGrid()) {
                if ($resolvedSize === null) {
                    Log::info('Warehouse recipe: size_code required for sized product', [
                        'product_id' => $entryId,
                    ]);

                    return [];
                }
            } else {
                $resolvedSize = null;
            }

            return $this->scaleCard(
                $this->techCards->findByProductAndSize($entryId, $resolvedSize),
                $lineQuantity,
                $entryId,
                $resolvedSize,
            );
        }

        $set = $this->sets->findById($entryId);
        if (! $set instanceof Set) {
            Log::info('Warehouse recipe: entry not product or set', [
                'branch_id' => $branchId,
                'entry_id' => $entryId,
            ]);

            return [];
        }

        $needs = [];
        foreach ($set->lines() as $setLine) {
            $memberId = $setLine->productId();
            $qty = $lineQuantity * (float) $setLine->quantity();
            $card = $this->techCards->findByProductAndSize($memberId, $setLine->sizeCode());
            foreach ($this->scaleCard($card, $qty, $memberId, $setLine->sizeCode()) as $need) {
                $needs[] = $need;
            }
        }

        return $needs;
    }

    /**
     * @return list<array{ingredient_ref: string, quantity: float, unit: string}>
     */
    private function scaleCard(?TechCard $card, float $multiplier, int $productId, ?string $sizeCode): array
    {
        if (! $card instanceof TechCard || $card->isEmpty()) {
            Log::info('Warehouse recipe: no tech card for product', [
                'product_id' => $productId,
                'size_code' => $sizeCode,
            ]);

            return [];
        }

        $needs = [];
        foreach ($card->lines() as $line) {
            $needs[] = [
                'ingredient_ref' => $line->ingredientRef(),
                'quantity' => $line->quantity() * $multiplier,
                'unit' => $line->unit(),
            ];
        }

        return $needs;
    }
}
