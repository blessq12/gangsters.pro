<?php

namespace App\Application\Client\Presenter;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Core\Order\ValueObject\OrderNumber;

/**
 * ACL: Order → контракт ЛК (не CRM ClientOrdersPort, не сырой OrderPresenter).
 */
final class ClientOrderHistoryPresenter
{
    private const KOPECKS_IN_RUBLE = 100;

    /**
     * @return list<array<string, mixed>>
     */
    public function presentMany(array $orders): array
    {
        $out = [];
        foreach ($orders as $order) {
            if ($order instanceof Order) {
                $out[] = $this->present($order);
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Order $order): array
    {
        $id = $order->hasId() ? $order->id() : 0;
        $items = [];
        foreach ($order->lines() as $line) {
            $kind = $this->lineKind($line);
            if ($kind === null) {
                continue;
            }
            $items[] = [
                'id' => $line->productId(),
                'product' => [
                    'name' => $line->name(),
                ],
                'quantity' => $line->quantity(),
                'row_total' => $this->kopecksToRubles($line->lineTotalKopecks()),
                'kind' => $kind,
            ];
        }

        return [
            'id' => $id,
            'number' => $id > 0 ? OrderNumber::format($id, $order->createdAt()) : null,
            'status' => $order->status()->value,
            'source' => $order->source(),
            'created_at' => $order->createdAt()->format(DATE_ATOM),
            'total' => $this->kopecksToRubles($order->grandTotalKopecks()),
            'items' => $items,
            'delivery' => [
                'method' => $order->delivery()->type()->value,
            ],
            'payment' => [
                'method' => $order->paymentMethod(),
            ],
        ];
    }

    /**
     * billable + promo; kind для UI: user|gift|complement.
     */
    private function lineKind(OrderLine $line): ?string
    {
        return match ($line->lineType()) {
            OrderLineType::Regular, OrderLineType::Set => 'user',
            OrderLineType::Gift => 'gift',
            OrderLineType::Complement => 'complement',
        };
    }

    private function kopecksToRubles(int $kopecks): float
    {
        return round($kopecks / self::KOPECKS_IN_RUBLE, 2);
    }
}
