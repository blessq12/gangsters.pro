<?php

namespace Tests\Application\Order;

use App\Application\Order\Command\OwnerForceCloseOrdersUseCase;
use App\Application\Order\DTO\OwnerForceCloseOrdersDto;
use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Order\Presenter\OrderPresenter;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\Repository\OrderNoteRepository;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\InMemoryKitchenTicketRepository;
use Tests\Application\Core\Support\InMemoryOrderPaymentSnapshotPort;
use Tests\Application\Core\Support\InMemoryOrderRepository;
use Tests\Application\Core\Support\InMemoryPaymentRepository;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Support\TestSlaPresenter;

final class OwnerForceCloseOrdersUseCaseTest extends TestCase
{
    private InMemoryOrderRepository $orders;

    private InMemoryKitchenTicketRepository $tickets;

    /** @var list<array{order_id: int, body: string}> */
    private array $noteLog = [];

    private RecordingDomainEventPublisher $events;

    private OwnerForceCloseOrdersUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = new InMemoryOrderRepository;
        $this->tickets = new InMemoryKitchenTicketRepository;
        $this->noteLog = [];
        $this->events = new RecordingDomainEventPublisher(static function (): void {});
        $notes = new class($this->noteLog) implements OrderNoteRepository
        {
            /** @param  list<array{order_id: int, body: string}>  $log */
            public function __construct(private array &$log) {}

            public function listByOrderId(int $orderId): array
            {
                return [];
            }

            public function countByOrderId(int $orderId): int
            {
                return 0;
            }

            public function countsByOrderIds(array $orderIds): array
            {
                return [];
            }

            public function add(int $orderId, string $body, ?int $authorEmployeeId, string $source = 'staff'): array
            {
                $this->log[] = ['order_id' => $orderId, 'body' => $body];

                return [
                    'id' => count($this->log),
                    'body' => $body,
                    'author_employee_id' => $authorEmployeeId,
                    'author_name' => null,
                    'author_role' => null,
                    'source' => 'staff',
                    'created_at' => (new DateTimeImmutable)->format(DATE_ATOM),
                ];
            }
        };

        $this->useCase = new OwnerForceCloseOrdersUseCase(
            $this->orders,
            $this->tickets,
            $notes,
            new AdminOrderPresenter(
                new OrderPresenter(new InMemoryOrderPaymentSnapshotPort(new InMemoryPaymentRepository)),
                TestSlaPresenter::empty(),
            ),
            $this->events,
            new ImmediateTransactionManager,
        );
    }

    public function test_закрывает_new_и_confirmed_без_тикета(): void
    {
        $newId = $this->seed(OrderStatus::New, 'chk-new')->id();
        $confirmedId = $this->seed(OrderStatus::Confirmed, 'chk-conf')->id();

        $result = $this->useCase->execute(new OwnerForceCloseOrdersDto(
            orderIds: [$newId, $confirmedId],
            outcome: 'delivered',
            reason: 'migration leftover',
            actorEmployeeId: 7,
        ));

        $this->assertSame(2, $result['closed_count']);
        $this->assertSame(0, $result['skipped_count']);
        $this->assertSame(OrderStatus::Delivered, $this->orders->findById($newId)?->status());
        $this->assertSame(OrderStatus::Delivered, $this->orders->findById($confirmedId)?->status());
        $this->assertCount(2, $this->noteLog);
        $this->assertTrue($this->hasStatusChanged());
    }

    public function test_скипает_если_есть_kitchen_ticket(): void
    {
        $order = $this->seed(OrderStatus::Confirmed, 'chk-ticket');
        $line = KitchenTicketLine::snapshot(1, 'Ролл', 1, false);
        $ticket = KitchenTicket::queue($order->id(), 2, [$line]);
        $this->tickets->enqueue($ticket);

        $result = $this->useCase->execute(new OwnerForceCloseOrdersDto(
            orderIds: [$order->id()],
            outcome: 'cancelled',
            reason: 'cleanup',
            actorEmployeeId: null,
        ));

        $this->assertSame(0, $result['closed_count']);
        $this->assertSame(1, $result['skipped_count']);
        $this->assertSame(OrderStatus::Confirmed, $this->orders->findById($order->id())?->status());
    }

    public function test_скипает_preparing(): void
    {
        $order = $this->seed(OrderStatus::Preparing, 'chk-prep');

        $result = $this->useCase->execute(new OwnerForceCloseOrdersDto(
            orderIds: [$order->id()],
            outcome: 'cancelled',
            reason: 'cleanup',
            actorEmployeeId: null,
        ));

        $this->assertSame(0, $result['closed_count']);
        $this->assertSame(1, $result['skipped_count']);
    }

    private int $nextSeedId = 100;

    private function seed(OrderStatus $status, string $checkoutId): Order
    {
        $id = $this->nextSeedId++;
        $order = Order::restore(
            id: $id,
            source: 'site',
            checkoutId: $checkoutId,
            partnerCode: null,
            externalOrderId: null,
            status: $status,
            lines: [new OrderLine(1, 'Ролл', 50000, 1, OrderLineType::Regular)],
            client: new OrderClientSnapshot(1, 'Анна', '+79990000000'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: new DateTimeImmutable('2026-12-01 12:00:00'),
            branchId: 2,
            paymentMethod: 'cash',
            scheduledAt: null,
        );
        $this->orders->save($order);

        return $this->orders->findById($id);
    }

    private function hasStatusChanged(): bool
    {
        foreach ($this->events->events as $event) {
            if ($event instanceof OrderStatusChanged) {
                return true;
            }
        }

        return false;
    }
}
