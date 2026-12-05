<?php

namespace App\Domain\Core\Order\Event;

/**
 * Состав позиций заказа изменён — Production пересобирает тикет по снимку.
 *
 * @phpstan-type ProductionLineSnapshot array{product_id: int, name: string, quantity: int, is_hot: bool, line_type: string, size_code?: string|null, size_label?: string|null}
 */
final readonly class OrderLinesChanged
{
    /**
     * @param  list<ProductionLineSnapshot>  $productionLines  кухня (без complement)
     * @param  list<ProductionLineSnapshot>  $packingComplements  сборка pack-only
     */
    public function __construct(
        public int $orderId,
        public array $productionLines,
        public int $grandTotalKopecks,
        public array $packingComplements = [],
    ) {}
}
