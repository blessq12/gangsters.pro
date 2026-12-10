<?php

namespace Tests\Application\Order;

use App\Application\Order\Command\AcceptOrderUseCase;
use App\Application\Order\Command\ReleaseToKitchenUseCase;
use App\Application\Order\Command\VerifyPreorderUseCase;
use App\Application\Order\DTO\AcceptOrderDto;
use App\Application\Order\DTO\ReleaseToKitchenDto;
use App\Application\Order\DTO\VerifyPreorderDto;
use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Order\Presenter\OrderPresenter;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderStatusChanged;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Infrastructure\Analytics\Listener\RecordOrderTransitionOnStatusChanged;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Infrastructure\Production\Listener\CreateKitchenTicketOnOrderConfirmed;
use DateTimeImmutable;
use InvalidArgumentException;
use Tests\Application\Core\Support\IdentityKitchenTicketProductionLinesExpander;
use Tests\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\InMemoryKitchenTicketRepository;
use Tests\Application\Core\Support\InMemoryOrderPaymentSnapshotPort;
use Tests\Application\Core\Support\InMemoryOrderRepository;
use Tests\Application\Core\Support\InMemoryPaymentRepository;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Support\TestSlaPresenter;
use Tests\Infrastructure\Analytics\ThrowingOrderTransitionFactRepository;

final class VerifyPreorderUseCaseTest extends TestCase
{
    private InMemoryOrderRepository $orders;

    private InMemoryKitchenTicketRepository $tickets;

    private RecordingDomainEventPublisher $events;

    private ImmediateTransactionManager $transaction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orders = new InMemoryOrderRepository;
        $this->tickets = new InMemoryKitchenTicketRepository;
        $this->transaction = new ImmediateTransactionManager;
        $this->events = new RecordingDomainEventPublisher(
            onEvent: function (object $event): void {
                if ($event instanceof OrderConfirmed) {
                    (new CreateKitchenTicketOnOrderConfirmed(
                        $this->tickets,
                        new IdentityKitchenTicketProductionLinesExpander,
                    ))->handle($event);
                }
            },
        );
    }

    public function test_verifyPreorder_ставит_confirmed_preorder_без_тикета(): void
    {
        $orderId = $this->seedPreorder()->id();

        $presented = $this->verifyUseCase()->execute(new VerifyPreorderDto(
            orderId: $orderId,
            actorEmployeeId: 7,
        ));

        $this->assertSame('confirmed_preorder', $presented['status']);
        $this->assertNull($this->tickets->findByOrderId($orderId));
        $this->assertFalse($this->hasOrderConfirmedFor($orderId));
    }

    public function test_releaseToKitchen_после_verify_создаёт_тикет(): void
    {
        $orderId = $this->seedPreorder(paymentMethod: 'cash')->id();
        $this->verifyUseCase()->execute(new VerifyPreorderDto(orderId: $orderId, actorEmployeeId: 7));

        $presented = $this->releaseUseCase()->execute(new ReleaseToKitchenDto(
            orderId: $orderId,
            actorEmployeeId: 3,
        ));

        $this->assertSame('confirmed', $presented['status']);
        $this->assertNotNull($this->tickets->findByOrderId($orderId));
        $this->assertTrue($this->hasOrderConfirmedFor($orderId));
    }

    public function test_accept_на_preorder_указывает_verify_preorder(): void
    {
        $orderId = $this->seedPreorder()->id();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('verify-preorder');

        $this->acceptUseCase()->execute(new AcceptOrderDto(orderId: $orderId));
    }

    public function test_verifyPreorder_завершается_если_analytics_падает(): void
    {
        $orderId = $this->seedPreorder()->id();
        $analytics = new RecordOrderTransitionOnStatusChanged(new ThrowingOrderTransitionFactRepository);
        $events = new RecordingDomainEventPublisher(
            onEvent: function (object $event) use ($analytics): void {
                if ($event instanceof OrderStatusChanged) {
                    $analytics->handle($event);
                }
                if ($event instanceof OrderConfirmed) {
                    (new CreateKitchenTicketOnOrderConfirmed(
                        $this->tickets,
                        new IdentityKitchenTicketProductionLinesExpander,
                    ))->handle($event);
                }
            },
        );

        $presented = (new VerifyPreorderUseCase(
            $this->orders,
            $this->presenter(),
            $events,
            $this->transaction,
        ))->execute(new VerifyPreorderDto(orderId: $orderId, actorEmployeeId: 7));

        $this->assertSame('confirmed_preorder', $presented['status']);
    }

    public function test_releaseToKitchen_повторный_вызов_идемпотентен_без_второго_OrderConfirmed(): void
    {
        $orderId = $this->seedPreorder(paymentMethod: 'cash')->id();
        $this->verifyUseCase()->execute(new VerifyPreorderDto(orderId: $orderId, actorEmployeeId: 7));

        $release = $this->releaseUseCase();
        $release->execute(new ReleaseToKitchenDto(orderId: $orderId, actorEmployeeId: 3));
        $release->execute(new ReleaseToKitchenDto(orderId: $orderId, actorEmployeeId: 3));

        $confirmCount = 0;
        foreach ($this->events->events as $event) {
            if ($event instanceof OrderConfirmed && $event->orderId === $orderId) {
                $confirmCount++;
            }
        }

        $this->assertSame(1, $confirmCount);
    }

    private function verifyUseCase(): VerifyPreorderUseCase
    {
        return new VerifyPreorderUseCase(
            $this->orders,
            $this->presenter(),
            $this->events,
            $this->transaction,
        );
    }

    private function releaseUseCase(): ReleaseToKitchenUseCase
    {
        return new ReleaseToKitchenUseCase(
            $this->orders,
            $this->presenter(),
            $this->events,
            $this->transaction,
        );
    }

    private function acceptUseCase(): AcceptOrderUseCase
    {
        return new AcceptOrderUseCase(
            $this->orders,
            $this->presenter(),
            $this->events,
            $this->transaction,
        );
    }

    private function presenter(): AdminOrderPresenter
    {
        return new AdminOrderPresenter(
            new OrderPresenter(new InMemoryOrderPaymentSnapshotPort(new InMemoryPaymentRepository)),
            TestSlaPresenter::empty(),
        );
    }

    private function seedPreorder(?string $paymentMethod = null): Order
    {
        $created = new DateTimeImmutable('2026-11-25 12:00:00');
        $scheduled = new DateTimeImmutable('2026-11-26 18:00:00');
        $order = Order::compose(
            checkoutId: 'chk-preorder-1',
            client: new OrderClientSnapshot(1, 'Анна', '+79990000000'),
            delivery: OrderDeliveryInfo::pickup(),
            lines: [new OrderLine(1, 'Ролл', 50000, 1, OrderLineType::Regular)],
            createdAt: $created,
            branchId: 2,
            scheduledAt: $scheduled,
        );
        if ($paymentMethod !== null) {
            $order->replacePaymentTerms($paymentMethod);
        }
        $this->orders->save($order);

        return $this->orders->findById($order->id());
    }

    private function hasOrderConfirmedFor(int $orderId): bool
    {
        foreach ($this->events->events as $event) {
            if ($event instanceof OrderConfirmed && $event->orderId === $orderId) {
                return true;
            }
        }

        return false;
    }
}