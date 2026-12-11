<?php

namespace Tests\Application\Core\Support;

use App\Domain\Core\Delivery\Routing\Port\DeliveryOrderStopSnapshotPort;
use App\Domain\Core\Order\ValueObject\OrderNumber;

final class InMemoryDeliveryOrderStopSnapshotPort implements DeliveryOrderStopSnapshotPort
{
    public function __construct(
        private readonly InMemoryOrderRepository $orders,
    ) {}

    public function findMany(array $orderIds): array
    {
        $map = [];
        foreach ($orderIds as $rawId) {
            $orderId = (int) $rawId;
            $order = $this->orders->findById($orderId);
            if ($order === null) {
                continue;
            }
            $delivery = $order->delivery();
            $address = $delivery->address();
            $client = $order->client();
            $id = $order->hasId() ? $order->id() : 0;
            $map[$orderId] = [
                'id' => $id,
                'number' => $id > 0 ? OrderNumber::format($id, $order->createdAt()) : null,
                'status' => $order->status()->value,
                'method' => $delivery->type()->value,
                'payment_method' => $order->paymentMethod(),
                'address' => $address === null ? null : [
                    'street' => $address->street(),
                    'house' => $address->house(),
                    'entrance' => $address->entrance(),
                    'floor' => $address->floor(),
                    'apartment' => $address->apartment(),
                    'comment' => $address->comment(),
                    'lat' => $address->lat(),
                    'lng' => $address->lng(),
                ],
                'client' => [
                    'name' => $client->name(),
                    'phone' => $client->phone(),
                ],
                'notes_count' => 0,
                'scheduled_at' => $order->scheduledAt()?->format(DATE_ATOM),
                'released_at' => $order->releasedAt()?->format(DATE_ATOM),
            ];
        }

        return $map;
    }
}
