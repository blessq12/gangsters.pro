<?php

namespace App\Application\Client\Query;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Order\ValueObject\OrderLine;
use InvalidArgumentException;

/**
 * Позиции для «Повторить заказ» (только billable, ownership по client_id).
 */
final class GetRepeatableOrderLinesUseCase
{
    private const KOPECKS_IN_RUBLE = 100;

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderBranchMenuSnapshotPort $menu,
    ) {}

    /**
     * @return array{
     *     available_lines: list<array<string, mixed>>,
     *     unavailable_lines: list<array{product_name: string}>
     * }
     */
    public function execute(int $clientId, int $orderId): array
    {
        if ($clientId < 1 || $orderId < 1) {
            throw new InvalidArgumentException('Заказ не найден.');
        }

        $order = $this->orders->findById($orderId);
        if (! $order instanceof Order || $order->clientId() !== $clientId) {
            throw new InvalidArgumentException('Заказ не найден.');
        }

        $branchId = $order->branchId();
        if ($branchId === null || $branchId < 1) {
            return [
                'available_lines' => [],
                'unavailable_lines' => $this->allBillableAsUnavailable($order),
            ];
        }

        $available = [];
        $unavailable = [];

        foreach ($order->lines() as $line) {
            if (! $line->isBillable()) {
                continue;
            }

            if ($this->isLineAvailable($branchId, $line)) {
                $available[] = $this->presentAvailable($line);
            } else {
                $unavailable[] = ['product_name' => $line->name()];
            }
        }

        return [
            'available_lines' => $available,
            'unavailable_lines' => $unavailable,
        ];
    }

    private function isLineAvailable(int $branchId, OrderLine $line): bool
    {
        if ($line->lineType() === OrderLineType::Set) {
            $sets = $this->menu->findAvailableSetsByBranchAndIds($branchId, [$line->productId()]);

            return isset($sets[$line->productId()]);
        }

        $offer = $this->menu->findOffer($branchId, $line->productId(), $line->sizeCode());

        return is_array($offer) && ($offer['is_available'] ?? false) === true;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentAvailable(OrderLine $line): array
    {
        return [
            'product_id' => $line->productId(),
            'product_name' => $line->name(),
            'quantity' => $line->quantity(),
            'unit_price_rubles' => round($line->unitPriceKopecks() / self::KOPECKS_IN_RUBLE, 2),
            'catalog_kind' => $line->lineType() === OrderLineType::Set ? 'set' : 'product',
            'size_code' => $line->sizeCode(),
            'size_label' => $line->sizeLabel(),
        ];
    }

    /**
     * @return list<array{product_name: string}>
     */
    private function allBillableAsUnavailable(Order $order): array
    {
        $rows = [];
        foreach ($order->lines() as $line) {
            if ($line->isBillable()) {
                $rows[] = ['product_name' => $line->name()];
            }
        }

        return $rows;
    }
}
