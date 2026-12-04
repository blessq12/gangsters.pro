<?php

namespace Tests\Application\Core\Support;

use App\Application\Production\Port\KitchenTicketProductionLinesExpanderPort;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;

/**
 * Тестовый expander: set не раскрывает (CoreFlow без меню), остальное 1:1.
 */
final class IdentityKitchenTicketProductionLinesExpander implements KitchenTicketProductionLinesExpanderPort
{
    public function expand(int $branchId, array $snapshots): array
    {
        $lines = [];
        foreach ($snapshots as $snapshot) {
            if (($snapshot['line_type'] ?? '') === OrderLineType::Set->value) {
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
}
