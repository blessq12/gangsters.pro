<?php

namespace Tests\Unit\Domain\Order;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderStatusChangedTest extends TestCase
{
    public function test_markReady_пишет_OrderStatusChanged(): void
    {
        $order = Order::restore(
            id: 8,
            source: 'site',
            checkoutId: 'c',
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Preparing,
            lines: [
                new OrderLine(1, 'Ролл', 10000, 1, OrderLineType::Regular),
            ],
            client: new OrderClientSnapshot(3, 'Клиент', '+79001112233'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-02-01T10:00:00+00:00'),
            branchId: 1,
            paymentMethod: 'cash',
        );

        $order->markReady();
        $events = $order->pullDomainEvents();
        $changed = null;
        foreach ($events as $event) {
            if ($event instanceof OrderStatusChanged) {
                $changed = $event;
                break;
            }
        }

        $this->assertNotNull($changed);
        $this->assertSame(8, $changed->orderId);
        $this->assertSame(3, $changed->clientId);
        $this->assertSame('ready', $changed->status);
        $this->assertSame('preparing', $changed->fromStatus);
        $this->assertNotSame('', $changed->number);
    }
}
