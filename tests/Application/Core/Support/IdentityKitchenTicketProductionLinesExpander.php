<?php

namespace Tests\Application\Core\Support;

use App\Application\Production\Port\KitchenTicketProductionLinesExpanderPort;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;

/**
 * Тестовый expander: set не раскрывает (CoreFlow без меню), complement → pack-only, остальное 1:1.
 */
final class IdentityKitchenTicketProductionLinesExpander implements KitchenTicketProductionLinesExpanderPort
{
    public function expand(int $branchId, array $snapshots): array
    {
        $lines = [];
        foreach ($snapshots as $snapshot) {
            $lineType = (string) ($snapshot['line_type'] ?? '');
            if ($lineType === OrderLineType::Set->value || $lineType === OrderLineType::Complement->value) {
                continue;
            }
            $sizeCode = isset($snapshot['size_code']) ? trim((string) $snapshot['size_code']) : '';
            $sizeLabel = isset($snapshot['size_label']) ? trim((string) $snapshot['size_label']) : '';
            $lines[] = KitchenTicketLine::snapshot(
                productId: (int) $snapshot['product_id'],
                name: (string) $snapshot['name'],
                quantity: (int) $snapshot['quantity'],
                isHot: (bool) ($snapshot['is_hot'] ?? false),
                sizeCode: $sizeCode !== '' ? $sizeCode : null,
                sizeLabel: $sizeLabel !== '' ? $sizeLabel : null,
            );
        }

        return $lines;
    }

    public function packOnlyComplements(array $snapshots): array
    {
        $lines = [];
        foreach ($snapshots as $snapshot) {
            $productId = (int) ($snapshot['product_id'] ?? 0);
            $quantity = (int) ($snapshot['quantity'] ?? 0);
            $name = trim((string) ($snapshot['name'] ?? ''));
            if ($productId < 1 || $quantity < 1 || $name === '') {
                continue;
            }
            $sizeCode = isset($snapshot['size_code']) ? trim((string) $snapshot['size_code']) : '';
            $sizeLabel = isset($snapshot['size_label']) ? trim((string) $snapshot['size_label']) : '';
            $lines[] = KitchenTicketLine::packOnlyComplement(
                productId: $productId,
                name: $name,
                quantity: $quantity,
                sizeCode: $sizeCode !== '' ? $sizeCode : null,
                sizeLabel: $sizeLabel !== '' ? $sizeLabel : null,
            );
        }

        return $lines;
    }
}
