<?php

namespace App\Application\Order\Presenter;

use App\Application\Order\Sla\SlaPresenter;
use App\Domain\Core\Order\Entity\Order;

final class AdminOrderPresenter
{
    public function __construct(
        private readonly OrderPresenter $orderPresenter,
        private readonly SlaPresenter $slaPresenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(Order $order): array
    {
        $payload = $this->orderPresenter->present($order);
        $payload['source'] = $order->source();
        $payload['partner_code'] = $order->partnerCode();
        $payload['external_order_id'] = $order->externalOrderId();
        $payload['sla'] = $this->slaPresenter->forOrder($order);

        return $payload;
    }

    /**
     * @param  list<Order>  $orders
     * @return list<array<string, mixed>>
     */
    public function presentList(array $orders): array
    {
        $result = [];
        foreach ($orders as $order) {
            $result[] = $this->present($order);
        }

        return $result;
    }
}
