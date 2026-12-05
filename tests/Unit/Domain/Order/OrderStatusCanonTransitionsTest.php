<?php

namespace Tests\Unit\Domain\Order;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryAddress;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderStatusCanonTransitionsTest extends TestCase
{
    public function test_confirm_остаётся_в_confirmed_без_preparing(): void
    {
        $order = $this->order(OrderStatus::Confirmed, pickup: true);
        $order->confirm();

        $this->assertSame(OrderStatus::Confirmed, $order->status());

        $events = $order->pullDomainEvents();
        $this->assertTrue($this->hasEvent($events, OrderConfirmed::class));
        $this->assertFalse($this->hasStatusChangedTo($events, 'preparing'));
    }

    public function test_startPreparing_из_confirmed_пишет_OrderStatusChanged(): void
    {
        $order = $this->order(OrderStatus::Confirmed, pickup: true);
        $order->startPreparing();

        $this->assertSame(OrderStatus::Preparing, $order->status());
        $changed = $this->firstStatusChanged($order->pullDomainEvents());
        $this->assertNotNull($changed);
        $this->assertSame('confirmed', $changed->fromStatus);
        $this->assertSame('preparing', $changed->status);
    }

    public function test_markReady_только_из_preparing(): void
    {
        $fromPreparing = $this->order(OrderStatus::Preparing, pickup: true);
        $fromPreparing->markReady();
        $this->assertSame(OrderStatus::Ready, $fromPreparing->status());

        $fromConfirmed = $this->order(OrderStatus::Confirmed, pickup: true);
        $this->expectException(\InvalidArgumentException::class);
        $fromConfirmed->markReady();
    }

    public function test_markDelivered_только_из_in_transit(): void
    {
        $inTransit = $this->order(OrderStatus::InTransit, pickup: false);
        $inTransit->markDelivered();
        $this->assertSame(OrderStatus::Delivered, $inTransit->status());

        $assigned = $this->order(OrderStatus::AssignedToRoute, pickup: false);
        $this->expectException(\InvalidArgumentException::class);
        $assigned->markDelivered();
    }

    public function test_pickup_packed_to_delivered_без_in_transit(): void
    {
        $order = $this->order(OrderStatus::Packed, pickup: true);
        $order->markDeliveredPickup();
        $this->assertSame(OrderStatus::Delivered, $order->status());
    }

    /**
     * @param  list<object>  $events
     */
    private function hasEvent(array $events, string $class): bool
    {
        foreach ($events as $event) {
            if ($event instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<object>  $events
     */
    private function hasStatusChangedTo(array $events, string $status): bool
    {
        foreach ($events as $event) {
            if ($event instanceof OrderStatusChanged && $event->status === $status) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<object>  $events
     */
    private function firstStatusChanged(array $events): ?OrderStatusChanged
    {
        foreach ($events as $event) {
            if ($event instanceof OrderStatusChanged) {
                return $event;
            }
        }

        return null;
    }

    private function order(OrderStatus $status, bool $pickup): Order
    {
        return Order::restore(
            id: 77,
            source: 'site',
            checkoutId: 'c-77',
            partnerCode: null,
            externalOrderId: null,
            status: $status,
            lines: [
                new OrderLine(1, 'Ролл', 10000, 1, OrderLineType::Regular),
            ],
            client: new OrderClientSnapshot(5, 'Клиент', '+79001112233'),
            delivery: $pickup
                ? OrderDeliveryInfo::pickup()
                : OrderDeliveryInfo::courier(
                    OrderDeliveryAddress::create('Ленина', '1', lat: 56.5, lng: 84.9),
                    'zone-1',
                    0,
                ),
            createdAt: new DateTimeImmutable('2026-02-01T10:00:00+00:00'),
            branchId: 1,
            paymentMethod: 'cash',
        );
    }
}
