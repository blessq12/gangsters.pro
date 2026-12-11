<?php

namespace Tests\Application\Order;

use App\Application\Order\Presenter\AdminOrderPresenter;
use App\Application\Order\Presenter\OrderPresenter;
use App\Application\Order\Query\ListAdminOrdersUseCase;
use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\InMemoryOrderPaymentSnapshotPort;
use Tests\Application\Core\Support\InMemoryOrderRepository;
use Tests\Application\Core\Support\InMemoryPaymentRepository;
use Tests\Application\Support\TestSlaPresenter;

final class ListAdminOrdersOpenScopeTest extends TestCase
{
    private InMemoryOrderRepository $orders;

    private ListAdminOrdersUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = new InMemoryOrderRepository;
        $this->useCase = new ListAdminOrdersUseCase(
            $this->orders,
            new AdminOrderPresenter(
                new OrderPresenter(new InMemoryOrderPaymentSnapshotPort(new InMemoryPaymentRepository)),
                TestSlaPresenter::empty(),
            ),
        );
    }

    public function test_open_only_возвращает_stuck_вне_дня_и_режет_terminal(): void
    {
        $today = new DateTimeImmutable('2026-12-11 12:00:00');
        $yesterday = new DateTimeImmutable('2026-12-10 18:00:00');

        $stuckAsap = $this->seed('chk-stuck-asap', $yesterday, null);
        $this->assertSame(OrderStatus::New, $stuckAsap->status());

        $todayNew = $this->seed('chk-today-new', $today, null);

        $futurePreorder = $this->seed(
            'chk-future-pre',
            $today,
            new DateTimeImmutable('2026-12-12 19:00:00'),
        );
        $this->assertSame(OrderStatus::Preorder, $futurePreorder->status());

        $cancelled = $this->seed('chk-cancelled', $yesterday, null);
        $cancelled->cancel();

        $from = new DateTimeImmutable('2026-12-11 00:00:00');
        $to = new DateTimeImmutable('2026-12-11 23:59:59');

        $dayPage = $this->useCase->execute(
            createdFrom: $from,
            createdTo: $to,
            openOnly: false,
        );
        $dayIds = $this->ids($dayPage['items']);
        $this->assertContains($todayNew->id(), $dayIds);
        $this->assertNotContains($stuckAsap->id(), $dayIds, 'Stuck ASAP вне сегодняшнего COALESCE-окна');
        $this->assertNotContains($futurePreorder->id(), $dayIds, 'Future preorder operational=завтра');

        $openPage = $this->useCase->execute(openOnly: true);
        $openIds = $this->ids($openPage['items']);
        $this->assertContains($stuckAsap->id(), $openIds);
        $this->assertContains($todayNew->id(), $openIds);
        $this->assertContains($futurePreorder->id(), $openIds);
        $this->assertNotContains($cancelled->id(), $openIds);
        $this->assertArrayNotHasKey(OrderStatus::Cancelled->value, $openPage['status_counts']);
    }

    public function test_open_only_игнорирует_from_to(): void
    {
        $stuck = $this->seed(
            'chk-ignore-day',
            new DateTimeImmutable('2026-12-01 10:00:00'),
            null,
        );

        $page = $this->useCase->execute(
            createdFrom: new DateTimeImmutable('2026-12-11 00:00:00'),
            createdTo: new DateTimeImmutable('2026-12-11 23:59:59'),
            openOnly: true,
        );

        $this->assertContains($stuck->id(), $this->ids($page['items']));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<int>
     */
    private function ids(array $items): array
    {
        return array_values(array_map(
            static fn (array $row): int => (int) $row['id'],
            $items,
        ));
    }

    private function seed(
        string $checkoutId,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $scheduledAt,
    ): Order {
        $order = Order::compose(
            checkoutId: $checkoutId,
            client: new OrderClientSnapshot(1, 'Анна', '+79990000000'),
            delivery: OrderDeliveryInfo::pickup(),
            lines: [new OrderLine(1, 'Ролл', 50000, 1, OrderLineType::Regular)],
            createdAt: $createdAt,
            branchId: 2,
            scheduledAt: $scheduledAt,
            source: 'backoffice',
        );
        $this->orders->save($order);

        return $this->orders->findById($order->id());
    }
}
