<?php

namespace Tests\Application\Order;

use App\Application\Order\Command\ReleaseToKitchenUseCase;
use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Order\Presenter\OrderPresenter;
use App\Console\Commands\ReleaseDuePreordersCommand;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\InMemoryOrderPaymentSnapshotPort;
use Tests\Application\Core\Support\InMemoryOrderRepository;
use Tests\Application\Core\Support\InMemoryPaymentRepository;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Support\TestSlaPresenter;

final class ReleaseDuePreordersCommandTest extends TestCase
{
    private InMemoryOrderRepository $orders;

    private RecordingDomainEventPublisher $events;

    private ImmediateTransactionManager $transaction;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->orders = new InMemoryOrderRepository;
        $this->transaction = new ImmediateTransactionManager;
        $this->events = new RecordingDomainEventPublisher(static function (object $event): void {
            unset($event);
        });
        $this->now = new DateTimeImmutable('2026-06-15 12:00:00');
    }

    public function test_list_confirmed_preorders_due_for_release_учитывает_sla_90_минут(): void
    {
        $due = $this->seedConfirmedPreorder($this->now->modify('+80 minutes'), id: 1);
        $notDue = $this->seedConfirmedPreorder($this->now->modify('+120 minutes'), id: 2);
        $this->orders->save($due);
        $this->orders->save($notDue);

        $listed = $this->orders->listConfirmedPreordersDueForRelease($this->now);

        $this->assertSame([1], array_map(static fn (Order $o): int => $o->id(), $listed));
    }

    public function test_command_выпускает_только_due_и_повторный_запуск_идемпотентен(): void
    {
        $dueId = 10;
        $farId = 11;
        $this->orders->save($this->seedConfirmedPreorder($this->now->modify('+80 minutes'), id: $dueId));
        $this->orders->save($this->seedConfirmedPreorder($this->now->modify('+120 minutes'), id: $farId));

        $command = new ReleaseDuePreordersCommand(
            $this->orders,
            $this->releaseUseCase(),
            $this->now,
        );

        $command->handle();

        $this->assertSame(OrderStatus::Confirmed, $this->orders->findById($dueId)?->status());
        $this->assertSame(OrderStatus::ConfirmedPreorder, $this->orders->findById($farId)?->status());

        $command->handle();

        $this->assertSame(OrderStatus::Confirmed, $this->orders->findById($dueId)?->status());
        $this->assertSame(OrderStatus::ConfirmedPreorder, $this->orders->findById($farId)?->status());
    }

    public function test_artisan_command_имеет_signature_orders_release_due_preorders(): void
    {
        $command = new ReleaseDuePreordersCommand(
            $this->orders,
            $this->releaseUseCase(),
        );

        $this->assertSame('orders:release-due-preorders', $command->getName());
    }

    private function releaseUseCase(): ReleaseToKitchenUseCase
    {
        return new ReleaseToKitchenUseCase(
            $this->orders,
            new AdminOrderPresenter(
                new OrderPresenter(new InMemoryOrderPaymentSnapshotPort(new InMemoryPaymentRepository)),
                TestSlaPresenter::empty(),
            ),
            $this->events,
            $this->transaction,
        );
    }

    private function seedConfirmedPreorder(DateTimeImmutable $scheduledAt, int $id): Order
    {
        return Order::restore(
            id: $id,
            source: 'site',
            checkoutId: 'chk-'.$id,
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::ConfirmedPreorder,
            lines: [
                new OrderLine(1, 'Ролл', 50000, 1, OrderLineType::Regular),
            ],
            client: new OrderClientSnapshot(1, 'Клиент', '+79990000000'),
            delivery: OrderDeliveryInfo::pickup(),
            createdAt: $this->now->modify('-2 days'),
            branchId: 1,
            paymentMethod: 'cash',
            scheduledAt: $scheduledAt,
        );
    }
}
