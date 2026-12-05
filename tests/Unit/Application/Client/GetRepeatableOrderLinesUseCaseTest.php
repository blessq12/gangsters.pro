<?php

namespace Tests\Unit\Application\Client;

use App\Application\Client\Query\GetRepeatableOrderLinesUseCase;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GetRepeatableOrderLinesUseCaseTest extends TestCase
{
    public function test_ownership_чужой_заказ(): void
    {
        $order = $this->order(clientId: 2);
        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findById')->with(10)->willReturn($order);

        $useCase = new GetRepeatableOrderLinesUseCase(
            $orders,
            $this->createMock(OrderBranchMenuSnapshotPort::class),
        );

        $this->expectException(InvalidArgumentException::class);
        $useCase->execute(1, 10);
    }

    public function test_available_и_unavailable_по_меню(): void
    {
        $order = $this->order(clientId: 5);
        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findById')->with(10)->willReturn($order);

        $menu = $this->createMock(OrderBranchMenuSnapshotPort::class);
        $menu->method('findOffer')->willReturnCallback(
            static function (int $branchId, int $productId, ?string $sizeCode): ?array {
                if ($productId === 11) {
                    return [
                        'catalog_item_id' => 11,
                        'is_available' => true,
                        'price_kopecks' => 50000,
                        'size_code' => null,
                    ];
                }

                return null;
            },
        );

        $useCase = new GetRepeatableOrderLinesUseCase($orders, $menu);
        $result = $useCase->execute(5, 10);

        $this->assertCount(1, $result['available_lines']);
        $this->assertSame(11, $result['available_lines'][0]['product_id']);
        $this->assertCount(1, $result['unavailable_lines']);
        $this->assertSame('Ушедший', $result['unavailable_lines'][0]['product_name']);
    }

    private function order(int $clientId): Order
    {
        return Order::restore(
            id: 10,
            source: 'site',
            checkoutId: 'c',
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Delivered,
            lines: [
                new OrderLine(11, 'Ролл', 50000, 1, OrderLineType::Regular),
                new OrderLine(99, 'Ушедший', 10000, 1, OrderLineType::Regular),
                new OrderLine(14, 'Подарок', 0, 1, OrderLineType::Gift),
            ],
            client: new OrderClientSnapshot($clientId, 'Клиент', '+79001112233'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable,
            branchId: 3,
            paymentMethod: 'cash',
        );
    }
}
