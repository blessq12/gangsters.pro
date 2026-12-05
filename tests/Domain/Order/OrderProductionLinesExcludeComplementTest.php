<?php

namespace Tests\Domain\Order;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderProductionLinesExcludeComplementTest extends TestCase
{
    public function test_complement_не_в_production_но_в_packing(): void
    {
        $order = Order::compose(
            checkoutId: 'test-pack-only',
            client: new OrderClientSnapshot(null, 'Тест', '+70000000000'),
            delivery: OrderDeliveryInfo::pickup(),
            lines: [
                new OrderLine(11, 'Ролл', 28000, 2, OrderLineType::Regular),
                new OrderLine(93, 'Соус', 0, 2, OrderLineType::Complement),
                new OrderLine(14, 'Подарок', 0, 1, OrderLineType::Gift),
            ],
            createdAt: new DateTimeImmutable,
            branchId: 1,
        );

        $productionTypes = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value,
            $order->productionLines(),
        );
        $this->assertSame(['regular', 'gift'], $productionTypes);

        $packingTypes = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value,
            $order->packingComplementLines(),
        );
        $this->assertSame(['complement'], $packingTypes);
        $this->assertCount(3, $order->lines());
    }

    public function test_confirm_кладёт_complements_в_packingComplements_события(): void
    {
        $order = Order::restore(
            id: 55,
            source: 'backoffice',
            checkoutId: 'test-confirm-pack',
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Confirmed,
            lines: [
                new OrderLine(11, 'Ролл', 28000, 4, OrderLineType::Regular),
                new OrderLine(93, 'Соус', 0, 2, OrderLineType::Complement),
            ],
            client: new OrderClientSnapshot(null, 'Тест', '+70000000000'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable,
            branchId: 1,
            paymentMethod: 'cash',
        );

        $order->confirm();
        $this->assertSame(OrderStatus::Confirmed, $order->status());
        $events = $order->pullDomainEvents();
        $confirmed = null;
        foreach ($events as $event) {
            if ($event instanceof OrderConfirmed) {
                $confirmed = $event;
                break;
            }
        }
        $this->assertNotNull($confirmed);
        $this->assertCount(1, $confirmed->productionLines);
        $this->assertSame('regular', $confirmed->productionLines[0]['line_type']);
        $this->assertCount(1, $confirmed->packingComplements);
        $this->assertSame('complement', $confirmed->packingComplements[0]['line_type']);
        $this->assertSame(93, $confirmed->packingComplements[0]['product_id']);
    }
}
