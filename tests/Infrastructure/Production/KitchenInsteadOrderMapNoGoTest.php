<?php

namespace Tests\Infrastructure\Production;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Core\Production\Event\AssemblyGateOpened;
use App\Domain\Core\Production\Event\CuttingGateOpened;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\KitchenTicketLinePacked;
use App\Infrastructure\Order\Listener\MarkOrderPackedOnKitchenTicketFullyPacked;
use App\Infrastructure\Order\Listener\MarkOrderReadyOnKitchenTicketCompleted;
use App\Infrastructure\Order\Listener\NoOpOrderStatusOnToBeKitchenGates;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use App\Infrastructure\Production\Support\KitchenToBeMode;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\InMemoryOrderRepository;

/**
 * X-OP-02 — INSTEAD без OD-ORDER-MAP = production NO-GO.
 * Гейты и ticket→Order listeners не двигают ready/packed.
 * Это fail-closed тест, не happy-path Delivery.
 */
final class KitchenInsteadOrderMapNoGoTest extends TestCase
{
    private InMemoryOrderRepository $orders;

    private KitchenToBeFlag $instead;

    protected function setUp(): void
    {
        $this->orders = new InMemoryOrderRepository;
        $this->instead = new KitchenToBeFlag(KitchenToBeMode::Instead);
        $this->orders->save($this->orderPreparing(90));
    }

    public function test_x_op_02_instead_blocked_by_order_map(): void
    {
        $this->assertTrue(
            $this->instead->insteadBlockedByOrderMap(),
            'NO-GO: INSTEAD + bridge false → insteadBlockedByOrderMap',
        );
        $this->assertFalse($this->instead->runsTicketFlow());
        $this->assertTrue($this->instead->runsTobeFlow());
    }

    public function test_x_op_02_nogo_гейты_не_дают_ready_packed(): void
    {
        $noop = new NoOpOrderStatusOnToBeKitchenGates;
        $noop->handle(new CuttingGateOpened(90));
        $noop->handle(new AssemblyGateOpened(90));

        $order = $this->orders->findById(90);
        $this->assertNotNull($order);
        $this->assertSame(
            OrderStatus::Preparing,
            $order->status(),
            'NO-GO: CuttingGate/AssemblyGate → Order status без изменений (OD-ORDER-MAP OPEN)',
        );
        $this->assertNotSame(OrderStatus::Ready, $order->status());
        $this->assertNotSame(OrderStatus::Packed, $order->status());
    }

    public function test_x_op_02_nogo_ticket_listeners_skip_на_instead(): void
    {
        (new MarkOrderReadyOnKitchenTicketCompleted($this->orders, $this->instead))
            ->handle(new KitchenTicketCompleted(
                orderId: 90,
                ticketId: 1,
                completedAt: new DateTimeImmutable('2026-12-02T15:00:00Z'),
            ));

        (new MarkOrderPackedOnKitchenTicketFullyPacked($this->orders, $this->instead))
            ->handle(new KitchenTicketLinePacked(
                orderId: 90,
                ticketId: 1,
                lineId: 1,
                employeeId: 7,
                packedAt: new DateTimeImmutable('2026-12-02T15:01:00Z'),
                allLinesPacked: true,
            ));

        $order = $this->orders->findById(90);
        $this->assertSame(
            OrderStatus::Preparing,
            $order->status(),
            'NO-GO: ticket→ready/packed skip на INSTEAD; Order застревает без map',
        );
    }

    private function orderPreparing(int $id): Order
    {
        return Order::restore(
            id: $id,
            source: 'backoffice',
            checkoutId: null,
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Preparing,
            lines: [new OrderLine(1, 'Ролл', 50000, 1, OrderLineType::Regular)],
            client: new OrderClientSnapshot(1, 'Клиент', '+79990001122'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-12-02 12:00:00'),
            branchId: 2,
            paymentId: 1,
            paymentMethod: 'cash',
            changeFromRubles: null,
        );
    }
}
