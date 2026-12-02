<?php

namespace Tests\Infrastructure\Production;

use App\Application\Production\Kitchen\Command\CancelKitchenUseCase;
use App\Application\Production\Kitchen\Command\OpenKitchenUseCase;
use App\Application\Production\Kitchen\Command\ResyncKitchenUseCase;
use App\Application\Production\Kitchen\DTO\OpenKitchenDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Domain\Core\Order\Event\OrderCancelled;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Event\WorkUnitCooked;
use App\Domain\Core\Production\Port\KitchenClassifyPort;
use App\Domain\Core\Production\Policy\CookDispatchPolicy;
use App\Domain\Core\Production\Policy\CutterDispatchPolicy;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Domain\Supporting\Warehouse\Port\ProductRecipeSnapshotPort;
use App\Domain\Supporting\Warehouse\Repository\IngredientRepository;
use App\Domain\Supporting\Warehouse\Repository\StockLevelRepository;
use App\Domain\Supporting\Warehouse\Repository\StockWriteOffRepository;
use App\Infrastructure\Order\Listener\NoOpOrderStatusOnToBeKitchenGates;
use App\Infrastructure\Production\Listener\CancelKitchenOnOrderCancelled;
use App\Infrastructure\Production\Listener\OpenKitchenOnOrderConfirmed;
use App\Infrastructure\Production\Listener\ResyncKitchenOnOrderLinesChanged;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use App\Infrastructure\Warehouse\Listener\WriteOffStockOnWorkUnitCooked;
use App\Domain\Core\Production\Event\AssemblyGateOpened;
use App\Domain\Core\Production\Event\CuttingGateOpened;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Production\Kitchen\Support\InMemoryOrderKitchenViewRepository;
use Tests\Application\Production\Kitchen\Support\InMemoryStationShiftRepository;

final class KitchenWiringListenersTest extends TestCase
{
    private InMemoryOrderKitchenViewRepository $kitchens;

    private KitchenFloorOrchestrator $floor;

    private OrderKitchenViewPresenter $presenter;

    private ImmediateTransactionManager $tx;

    private RecordingDomainEventPublisher $events;

    private KitchenClassifyPort $classify;

    /** @var object{drafts: list<WorkUnitDraft>} */
    private object $classifyBag;

    protected function setUp(): void
    {
        $this->kitchens = new InMemoryOrderKitchenViewRepository;
        $shifts = new InMemoryStationShiftRepository;
        $this->events = new RecordingDomainEventPublisher(static function (): void {});
        $this->presenter = new OrderKitchenViewPresenter;
        $this->tx = new ImmediateTransactionManager;
        $this->floor = new KitchenFloorOrchestrator(
            $this->kitchens,
            $shifts,
            new CookDispatchPolicy,
            new CutterDispatchPolicy,
            $this->events,
        );
        $this->classifyBag = new class
        {
            /** @var list<WorkUnitDraft> */
            public array $drafts = [];
        };
        $bag = $this->classifyBag;
        $this->classify = new class($bag) implements KitchenClassifyPort
        {
            public function __construct(private object $bag) {}

            public function expandAndClassify(int $orderId, int $branchId): array
            {
                return $this->bag->drafts !== []
                    ? $this->bag->drafts
                    : [new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary)];
            }
        };
    }

    public function test_flag_default_forced_off(): void
    {
        $this->assertFalse((new KitchenToBeFlag)->enabled());
        $this->assertFalse((new KitchenToBeFlag(false))->enabled());
        $this->assertTrue((new KitchenToBeFlag(true))->enabled());
    }

    public function test_open_при_flag_off_не_создаёт_кухню(): void
    {
        $listener = new OpenKitchenOnOrderConfirmed(
            new KitchenToBeFlag(false),
            $this->openUseCase(),
        );

        $listener->handle($this->confirmed(10, 2));

        $this->assertNull($this->kitchens->findByOrderId(10));
    }

    public function test_open_при_flag_on_открывает_кухню(): void
    {
        $listener = new OpenKitchenOnOrderConfirmed(
            new KitchenToBeFlag(true),
            $this->openUseCase(),
        );

        $listener->handle($this->confirmed(10, 2));

        $view = $this->kitchens->findByOrderId(10);
        $this->assertNotNull($view);
        $this->assertSame(2, $view->branchId());
        $this->assertCount(1, $view->units());
    }

    public function test_cancel_resync_под_флагом(): void
    {
        (new OpenKitchenOnOrderConfirmed(
            new KitchenToBeFlag(true),
            $this->openUseCase(),
        ))->handle($this->confirmed(11, 2));

        $this->classifyBag->drafts = [
            new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
            new WorkUnitDraft(2, 'Ролл2', WorkUnitClass::Ordinary),
        ];

        (new ResyncKitchenOnOrderLinesChanged(
            new KitchenToBeFlag(true),
            $this->kitchens,
            $this->classify,
            new ResyncKitchenUseCase(
                $this->kitchens,
                $this->floor,
                $this->presenter,
                $this->events,
                $this->tx,
            ),
        ))->handle(new OrderLinesChanged(11, [], 1000));

        $active = array_values(array_filter(
            $this->kitchens->findByOrderId(11)->units(),
            static fn ($u): bool => $u->isActive(),
        ));
        $this->assertCount(2, $active);

        (new CancelKitchenOnOrderCancelled(
            new KitchenToBeFlag(true),
            new CancelKitchenUseCase(
                $this->kitchens,
                $this->floor,
                $this->presenter,
                $this->events,
                $this->tx,
            ),
        ))->handle(new OrderCancelled(11, 'preparing', 1000, 'cash'));

        $this->assertTrue($this->kitchens->findByOrderId(11)->isCancelled());
    }

    public function test_cancel_resync_при_flag_off_noop(): void
    {
        (new OpenKitchenUseCase(
            $this->kitchens,
            $this->classify,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        ))->execute(new OpenKitchenDto(12, 2, [
            new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
        ]));

        (new ResyncKitchenOnOrderLinesChanged(
            new KitchenToBeFlag(false),
            $this->kitchens,
            $this->classify,
            new ResyncKitchenUseCase(
                $this->kitchens,
                $this->floor,
                $this->presenter,
                $this->events,
                $this->tx,
            ),
        ))->handle(new OrderLinesChanged(12, [], 1000));

        $this->assertCount(1, $this->kitchens->findByOrderId(12)->units());

        (new CancelKitchenOnOrderCancelled(
            new KitchenToBeFlag(false),
            new CancelKitchenUseCase(
                $this->kitchens,
                $this->floor,
                $this->presenter,
                $this->events,
                $this->tx,
            ),
        ))->handle(new OrderCancelled(12, 'preparing', 1000, null));

        $this->assertFalse($this->kitchens->findByOrderId(12)->isCancelled());
    }

    public function test_write_off_при_flag_off_не_дергает_recipes(): void
    {
        $called = false;
        $recipes = new class($called) implements ProductRecipeSnapshotPort
        {
            public function __construct(private bool &$called) {}

            public function resolveNeeds(int $branchId, array $lines): array
            {
                $this->called = true;

                return [];
            }
        };

        $listener = new WriteOffStockOnWorkUnitCooked(
            new KitchenToBeFlag(false),
            $this->kitchens,
            $recipes,
            $this->createStub(IngredientRepository::class),
            $this->createStub(StockLevelRepository::class),
            $this->createStub(StockWriteOffRepository::class),
        );

        $listener->handle(new WorkUnitCooked(1, 'u1', 5));

        $this->assertFalse($called);
    }

    public function test_od_order_map_noop_на_гейтах(): void
    {
        $noop = new NoOpOrderStatusOnToBeKitchenGates;
        $noop->handle(new CuttingGateOpened(1));
        $noop->handle(new AssemblyGateOpened(1));
        $this->assertTrue(true);
    }

    private function openUseCase(): OpenKitchenUseCase
    {
        return new OpenKitchenUseCase(
            $this->kitchens,
            $this->classify,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
    }

    private function confirmed(int $orderId, int $branchId): OrderConfirmed
    {
        return new OrderConfirmed(
            orderId: $orderId,
            branchId: $branchId,
            amountKopecks: 1000,
            paymentMethod: 'cash',
            changeFromRubles: null,
            productionLines: [
                ['product_id' => 1, 'name' => 'Ролл', 'quantity' => 1],
            ],
        );
    }
}
