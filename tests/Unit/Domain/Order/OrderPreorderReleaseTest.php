<?php

namespace Tests\Unit\Domain\Order;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderPreorderReleaseTest extends TestCase
{
    public function test_verifyPreorder_из_preorder_без_OrderConfirmed(): void
    {
        $scheduled = new DateTimeImmutable('2026-12-20T18:00:00+00:00');
        $order = $this->preorderOrder($scheduled);

        $order->verifyPreorder(7);

        $this->assertSame(OrderStatus::ConfirmedPreorder, $order->status());
        $events = $order->pullDomainEvents();
        $this->assertFalse($this->hasEvent($events, OrderConfirmed::class));
        $this->assertTrue($this->hasStatusChangedTo($events, 'confirmed_preorder'));

        $changed = $this->firstStatusChanged($events);
        $this->assertNotNull($changed);
        $this->assertInstanceOf(DateTimeImmutable::class, $changed->occurredAt);
    }

    public function test_releaseToKitchen_из_confirmed_preorder_пишет_OrderConfirmed(): void
    {
        $order = $this->confirmedPreorderOrder();

        $order->releaseToKitchen(null);

        $this->assertSame(OrderStatus::Confirmed, $order->status());
        $this->assertInstanceOf(DateTimeImmutable::class, $order->releasedAt());
        $events = $order->pullDomainEvents();
        $this->assertTrue($this->hasEvent($events, OrderConfirmed::class));
        $this->assertTrue($this->hasStatusChangedTo($events, 'confirmed'));
    }

    public function test_releaseToKitchen_не_перезаписывает_releasedAt(): void
    {
        $order = $this->confirmedPreorderOrder();
        $order->releaseToKitchen(null);
        $first = $order->releasedAt();
        $this->assertNotNull($first);
        $order->pullDomainEvents();

        $order->releaseToKitchen(null);

        $this->assertSame($first, $order->releasedAt());
    }

    public function test_releaseToKitchen_из_confirmed_идемпотентен(): void
    {
        $order = $this->confirmedPreorderOrder();
        $order->releaseToKitchen(null);
        $order->pullDomainEvents();

        $order->releaseToKitchen(null);

        $this->assertSame(OrderStatus::Confirmed, $order->status());
        $this->assertFalse($this->hasEvent($order->pullDomainEvents(), OrderConfirmed::class));
    }

    public function test_accept_из_preorder_запрещён(): void
    {
        $scheduled = new DateTimeImmutable('2026-12-20T18:00:00+00:00');
        $order = $this->preorderOrder($scheduled);

        $this->expectException(\InvalidArgumentException::class);
        $order->accept();
    }

    public function test_cancel_из_confirmed_preorder_разрешён(): void
    {
        $order = $this->confirmedPreorderOrder();

        $order->cancel();

        $this->assertSame(OrderStatus::Cancelled, $order->status());
        $this->assertTrue($this->hasStatusChangedTo($order->pullDomainEvents(), 'cancelled'));
    }

    private function preorderOrder(DateTimeImmutable $scheduledAt): Order
    {
        return Order::restore(
            id: 1,
            source: 'site',
            checkoutId: 'c-1',
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Preorder,
            lines: [
                new OrderLine(1, 'Ролл', 10000, 1, OrderLineType::Regular),
            ],
            client: new OrderClientSnapshot(5, 'Клиент', '+79001112233'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-02-01T10:00:00+00:00'),
            branchId: 1,
            paymentMethod: 'cash',
            scheduledAt: $scheduledAt,
        );
    }

    private function confirmedPreorderOrder(): Order
    {
        return Order::restore(
            id: 2,
            source: 'site',
            checkoutId: 'c-2',
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::ConfirmedPreorder,
            lines: [
                new OrderLine(1, 'Ролл', 10000, 1, OrderLineType::Regular),
            ],
            client: new OrderClientSnapshot(5, 'Клиент', '+79001112233'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-02-01T10:00:00+00:00'),
            branchId: 1,
            paymentMethod: 'cash',
            scheduledAt: new DateTimeImmutable('2026-12-20T18:00:00+00:00'),
        );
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
}