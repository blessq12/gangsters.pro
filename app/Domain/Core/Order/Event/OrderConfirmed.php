<?php

namespace App\Domain\Core\Order\Event;

/**
 * Заказ подтверждён и назначен на филиал.
 * Production создаёт KitchenTicket со снимком позиций; Payment — поручение.
 *
 * @phpstan-type ProductionLineSnapshot array{product_id: int, name: string, quantity: int, is_hot: bool, line_type: string, size_code?: string|null, size_label?: string|null}
 */
final readonly class OrderConfirmed
{
    /**
     * @param  list<ProductionLineSnapshot>  $productionLines  кухня (без complement)
     * @param  list<ProductionLineSnapshot>  $packingComplements  сборка pack-only
     */
    public function __construct(
        public int $orderId,
        public int $branchId,
        public int $amountKopecks,
        public string $paymentMethod,
        public ?int $changeFromRubles,
        public array $productionLines,
        public array $packingComplements = [],
        public ?int $actorEmployeeId = null,
    ) {}
}
