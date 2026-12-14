<?php

namespace Tests\Unit\Domain\Order;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryAddress;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderPhaseMarksTest extends TestCase
{
    public function test_status_transitions_fill_phase_marks_once(): void
    {
        $order = $this->order(OrderStatus::New, pickup: true);
        $order->accept();
        $order->confirm();
        $order->startPreparing();
        $order->markReady();
        $order->markPacked();
        $order->markDeliveredPickup();

        $marks = $order->phaseMarks()->toArray();
        $this->assertArrayHasKey('confirmed', $marks);
        $this->assertArrayHasKey('preparing', $marks);
        $this->assertArrayHasKey('ready', $marks);
        $this->assertArrayHasKey('packed', $marks);
        $this->assertArrayHasKey('delivered', $marks);
        $this->assertNotNull($order->releasedAt());
        $this->assertSame(
            $order->releasedAt()?->format(DATE_ATOM),
            $marks['confirmed'],
        );

        $preparing = $this->order(OrderStatus::Confirmed, pickup: true);
        $preparing->startPreparing();
        $before = $preparing->phaseMarks()->toArray()['preparing'];
        $preparing->syncStatusFromKitchenProgress(allDone: false, allPacked: false);
        $this->assertSame($before, $preparing->phaseMarks()->toArray()['preparing']);
    }

    public function test_cancel_and_write_off_reason_set_once(): void
    {
        $cancelled = $this->order(OrderStatus::Confirmed, pickup: true);
        $cancelled->cancel(reason: 'client_request');
        $this->assertSame('client_request', $cancelled->cancelReason());
        $this->assertArrayHasKey('cancelled', $cancelled->phaseMarks()->toArray());

        $written = $this->order(OrderStatus::InTransit, pickup: false);
        $written->writeOff('no_answer');
        $this->assertSame('no_answer', $written->writeOffReason());
        $this->assertArrayHasKey('written_off', $written->phaseMarks()->toArray());
    }

    private function order(OrderStatus $status, bool $pickup): Order
    {
        return Order::restore(
            id: 91,
            source: 'site',
            checkoutId: 'c-91',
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
            createdAt: new DateTimeImmutable('2026-12-14T10:00:00+07:00'),
            branchId: 1,
            paymentMethod: 'cash',
        );
    }
}
