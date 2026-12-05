<?php

namespace Tests\Unit\Application\Client;

use App\Application\Client\Presenter\ClientOrderHistoryPresenter;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryAddress;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ClientOrderHistoryPresenterTest extends TestCase
{
    public function test_present_под_контракт_лк(): void
    {
        $order = Order::restore(
            id: 42,
            source: 'site',
            checkoutId: 'c-1',
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Delivered,
            lines: [
                new OrderLine(11, 'Ролл', 50000, 2, OrderLineType::Regular),
                new OrderLine(14, 'Подарок', 0, 1, OrderLineType::Gift),
                new OrderLine(93, 'Соус', 0, 1, OrderLineType::Complement),
            ],
            client: new OrderClientSnapshot(7, 'Анна', '+79001112233'),
            delivery: OrderDeliveryInfo::courier(
                address: OrderDeliveryAddress::create(
                    street: 'Ленина',
                    house: '1',
                ),
                zoneId: 'z1',
                feeKopecks: 15000,
            ),
            createdAt: new DateTimeImmutable('2026-01-15T12:00:00+00:00'),
            branchId: 1,
            paymentMethod: 'cash',
        );

        $row = (new ClientOrderHistoryPresenter)->present($order);

        $this->assertSame(42, $row['id']);
        $this->assertSame('delivered', $row['status']);
        $this->assertSame('site', $row['source']);
        $this->assertSame(1150.0, $row['total']);
        $this->assertSame('courier', $row['delivery']['method']);
        $this->assertSame('cash', $row['payment']['method']);
        $this->assertCount(3, $row['items']);
        $this->assertSame('user', $row['items'][0]['kind']);
        $this->assertSame('Ролл', $row['items'][0]['product']['name']);
        $this->assertSame(1000.0, $row['items'][0]['row_total']);
        $this->assertSame('gift', $row['items'][1]['kind']);
        $this->assertSame('complement', $row['items'][2]['kind']);
        $this->assertNotEmpty($row['number']);
        $this->assertSame('2026-01-15T12:00:00+00:00', $row['created_at']);
    }
}
