<?php

namespace App\Infrastructure\Production\Service;

use App\Application\Production\Port\KitchenTicketProductionLinesExpanderPort;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\SystemTagCodes;
use Illuminate\Support\Facades\Log;

/**
 * Раскрывает production snapshots (в т.ч. set) в cookable KitchenTicketLine.
 * Состав сета — Catalog\Set (без branch price); size_code члена фиксируется в сетке.
 * isHot члена сета — из тега товара «hot» на момент раскрытия.
 */
final class KitchenTicketProductionLinesExpander implements KitchenTicketProductionLinesExpanderPort
{
    public function __construct(
        private readonly SetRepository $sets,
        private readonly CatalogItemRepository $catalog,
        private readonly ProductTagRepository $productTags,
    ) {}

    /**
     * @param  list<array{product_id: int, name: string, quantity: int, is_hot?: bool, line_type?: string, size_code?: string|null, size_label?: string|null}>  $snapshots
     * @return list<KitchenTicketLine>
     */
    public function expand(int $branchId, array $snapshots): array
    {
        $lines = [];
        foreach (array_values($snapshots) as $index => $snapshot) {
            $lineType = (string) ($snapshot['line_type'] ?? OrderLineType::Regular->value);
            // Complement — только pack-only на тикете, не в кухонной очереди.
            if ($lineType === OrderLineType::Complement->value) {
                continue;
            }
            if ($lineType === OrderLineType::Set->value) {
                foreach ($this->expandSet($branchId, $index, $snapshot) as $memberLine) {
                    $lines[] = $memberLine;
                }

                continue;
            }

            $sizeCode = $this->normalizeNullableString($snapshot['size_code'] ?? null);
            $sizeLabel = $this->normalizeNullableString($snapshot['size_label'] ?? null);

            $lines[] = KitchenTicketLine::snapshot(
                productId: (int) $snapshot['product_id'],
                name: (string) $snapshot['name'],
                quantity: (int) $snapshot['quantity'],
                isHot: (bool) ($snapshot['is_hot'] ?? false),
                sizeCode: $sizeCode,
                sizeLabel: $sizeLabel,
            );
        }

        return $lines;
    }

    /**
     * Комплектные → pack-only линии (сразу done, не hot/cold).
     *
     * @param  list<array{product_id: int, name: string, quantity: int, line_type?: string, size_code?: string|null, size_label?: string|null}>  $snapshots
     * @return list<KitchenTicketLine>
     */
    public function packOnlyComplements(array $snapshots): array
    {
        $lines = [];
        foreach ($snapshots as $snapshot) {
            $lineType = (string) ($snapshot['line_type'] ?? OrderLineType::Complement->value);
            if ($lineType !== OrderLineType::Complement->value) {
                continue;
            }
            $productId = (int) ($snapshot['product_id'] ?? 0);
            $quantity = (int) ($snapshot['quantity'] ?? 0);
            $name = trim((string) ($snapshot['name'] ?? ''));
            if ($productId < 1 || $quantity < 1 || $name === '') {
                continue;
            }
            $lines[] = KitchenTicketLine::packOnlyComplement(
                productId: $productId,
                name: $name,
                quantity: $quantity,
                sizeCode: $this->normalizeNullableString($snapshot['size_code'] ?? null),
                sizeLabel: $this->normalizeNullableString($snapshot['size_label'] ?? null),
            );
        }

        return $lines;
    }

    /**
     * @param  array{product_id: int, name: string, quantity: int, is_hot?: bool, line_type?: string}  $snapshot
     * @return list<KitchenTicketLine>
     */
    private function expandSet(int $branchId, int $index, array $snapshot): array
    {
        $setId = (int) $snapshot['product_id'];
        $setQty = (int) $snapshot['quantity'];
        if ($setId < 1 || $setQty < 1) {
            return [];
        }

        $set = $this->sets->findById($setId);
        if (! $set instanceof Set) {
            $this->warn('Kitchen ticket set expand: set not found', [
                'branch_id' => $branchId,
                'set_id' => $setId,
                'snapshot_index' => $index,
            ]);

            return [];
        }

        $composition = $this->collapseComposition($set);
        if ($composition === []) {
            $this->warn('Kitchen ticket set expand: empty composition', [
                'branch_id' => $branchId,
                'set_id' => $setId,
                'set_name' => $set->name(),
                'snapshot_index' => $index,
            ]);

            return [];
        }

        $memberIds = [];
        foreach ($composition as $row) {
            $memberIds[] = $row['product_id'];
        }
        $memberIds = array_values(array_unique($memberIds));
        $products = $this->loadProductsByIds($memberIds);
        $tagsByProductId = $this->productTags->findTagCodesByProductIds($memberIds);
        $setName = $set->name() !== '' ? $set->name() : (string) $snapshot['name'];
        $setRef = sprintf('set:%d:%d', $index, $setId);

        $lines = [];
        foreach ($composition as $row) {
            $productId = $row['product_id'];
            $sizeCode = $row['size_code'];
            $product = $products[$productId] ?? null;
            $baseName = $product instanceof Product
                ? $product->name()
                : sprintf('Товар #%d', $productId);
            $isHot = in_array(SystemTagCodes::HOT, $tagsByProductId[$productId] ?? [], true);
            $sizeLabel = null;
            if ($sizeCode !== null && $product instanceof Product) {
                $size = $product->findSize($sizeCode);
                $sizeLabel = $size?->label() ?? $sizeCode;
            }

            if (! $product instanceof Product) {
                $this->warn('Kitchen ticket set expand: member product missing', [
                    'branch_id' => $branchId,
                    'set_id' => $setId,
                    'product_id' => $productId,
                ]);
            }

            $name = $sizeLabel !== null ? $baseName.' · '.$sizeLabel : $baseName;

            $lines[] = KitchenTicketLine::snapshot(
                productId: $productId,
                name: $name,
                quantity: $row['quantity'] * $setQty,
                isHot: $isHot,
                setId: $setId,
                setName: $setName,
                setRef: $setRef,
                sizeCode: $sizeCode,
                sizeLabel: $sizeLabel,
            );
        }

        return $lines;
    }

    /**
     * @return list<array{product_id: int, size_code: string|null, quantity: int}>
     */
    private function collapseComposition(Set $set): array
    {
        /** @var array<string, array{product_id: int, size_code: string|null, quantity: int}> $quantities */
        $quantities = [];
        foreach ($set->lines() as $line) {
            $key = $line->productId().'|'.($line->sizeCode() ?? '');
            if (! isset($quantities[$key])) {
                $quantities[$key] = [
                    'product_id' => $line->productId(),
                    'size_code' => $line->sizeCode(),
                    'quantity' => 0,
                ];
            }
            $quantities[$key]['quantity'] += $line->quantity();
        }

        return array_values($quantities);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, Product>
     */
    private function loadProductsByIds(array $ids): array
    {
        $indexed = [];
        foreach ($ids as $id) {
            $product = $this->catalog->findProductById($id);
            if ($product instanceof Product) {
                $indexed[$id] = $product;
            }
        }

        return $indexed;
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function warn(string $message, array $context): void
    {
        try {
            Log::warning($message, $context);
        } catch (\Throwable) {
            // unit-тесты без контейнера: след — ассерты на пустой expand
        }
    }
}
