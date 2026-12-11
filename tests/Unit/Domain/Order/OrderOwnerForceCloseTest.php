<?php

namespace Tests\Unit\Domain\Order;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderPickedUp;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderOwnerForceCloseTest extends TestCase
{
    public function test_force_close_delivered_из_new(): void
    {
        $order = $this->order(OrderStatus::New);
        $order->ownerForceClose('delivered');

        $this->assertSame(OrderStatus::Delivered, $order->status());
        $events = $order->pullDomainEvents();
        $this->assertTrue($this->has($events, OrderStatusChanged::class));
        $this->assertTrue($this->has($events, OrderPickedUp::class));
    }

    public function test_force_close_cancelled_из_confirmed(): void
    {
        $order = $this->order(OrderStatus::Confirmed);
        $order->ownerForceClose('cancelled');

        $this->assertSame(OrderStatus::Cancelled, $order->status());
        $events = $order->pullDomainEvents();
        $this->assertTrue($this->has($events, OrderCancelled::class));
        $this->assertTrue($this->has($events, OrderStatusChanged::class));
    }

    public function test_force_close_из_preparing_запрещён(): void
    {
        $order = $this->order(OrderStatus::Preparing);
        $this->expectException(\InvalidArgumentException::class);
        $order->ownerForceClose('cancelled');
    }

    private function order(OrderStatus $status): Order
    {
        return Order::restore(
            id: 9,
            source: 'site',
            checkoutId: 'chk-9',
            partnerCode: null,
            externalOrderId: null,
            status: $status,
            lines: [new OrderLine(1, 'Ролл', 10000, 1, OrderLineType::Regular)],
            client: new OrderClientSnapshot(1, 'Клиент', '+79001112233'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-01-01T10:00:00+00:00'),
            branchId: 2,
            paymentMethod: 'cash',
            scheduledAt: null,
        );
    }

    /**
     * @param  list<object>  $events
     */
    private function has(array $events, string $class): bool
    {
        foreach ($events as $event) {
            if ($event instanceof $class) {
                return true;
            }
        }

        return false;
    }
}
