<?php

namespace Tests\Infrastructure\Production;

use App\Application\Production\Kitchen\Command\ResyncKitchenUseCase;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Domain\Core\Order\Event\OrderLinesChanged;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Port\KitchenClassifyPort;
use App\Domain\Core\Production\Policy\CookDispatchPolicy;
use App\Domain\Core\Production\Policy\CutterDispatchPolicy;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Infrastructure\Production\Listener\ResyncKitchenOnOrderLinesChanged;
use App\Infrastructure\Production\Listener\ResyncKitchenTicketOnOrderLinesChanged;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use App\Infrastructure\Production\Support\KitchenToBeMode;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\InMemoryKitchenTicketRepository;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Production\Kitchen\Support\InMemoryOrderKitchenViewRepository;
use Tests\Application\Production\Kitchen\Support\InMemoryStationShiftRepository;

/**
 * ORD-05 / PRD-T-05 / PRD-U-06: OrderLinesChanged → ticket ± kitchen resync по mode.
 */
final class KitchenLinesChangedResyncModeMatrixTest extends TestCase
{
    private InMemoryKitchenTicketRepository $tickets;

    private InMemoryOrderKitchenViewRepository $kitchens;

    /** @var object{drafts: list<WorkUnitDraft>} */
    private object $classifyBag;

    private KitchenClassifyPort $classify;

    private ResyncKitchenUseCase $resyncKitchen;

    protected function setUp(): void
    {
        $this->tickets = new InMemoryKitchenTicketRepository;
        $this->kitchens = new InMemoryOrderKitchenViewRepository;
        $events = new RecordingDomainEventPublisher(static function (): void {});
        $floor = new KitchenFloorOrchestrator(
            $this->kitchens,
            new InMemoryStationShiftRepository,
            new CookDispatchPolicy,
            new CutterDispatchPolicy,
            $events,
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
                return $this->bag->drafts;
            }
        };
        $this->resyncKitchen = new ResyncKitchenUseCase(
            $this->kitchens,
            $floor,
            new OrderKitchenViewPresenter,
            $events,
            new ImmediateTransactionManager,
        );
    }

    public function test_ord05_mode_off_только_ticket_resync(): void
    {
        $this->seedDual(orderId: 201);
        $this->dispatchResync(orderId: 201, flag: new KitchenToBeFlag(KitchenToBeMode::Off));

        $ticket = $this->tickets->findByOrderId(201);
        $kitchen = $this->kitchens->findByOrderId(201);

        $this->assertCount(2, $ticket->lines(), 'PRD-T-05: ticket resync при off');
        $this->assertSame('Суп', $ticket->lines()[0]->name());
        $this->assertCount(1, $this->activeUnits($kitchen), 'PRD-U-06: kitchen resync skip при off');
    }

    public function test_ord05_mode_parallel_dual_resync(): void
    {
        $this->seedDual(orderId: 202);
        $this->dispatchResync(orderId: 202, flag: new KitchenToBeFlag(KitchenToBeMode::Parallel));

        $ticket = $this->tickets->findByOrderId(202);
        $kitchen = $this->kitchens->findByOrderId(202);

        $this->assertCount(2, $ticket->lines(), 'PRD-T-05: ticket resync при parallel');
        $this->assertCount(2, $this->activeUnits($kitchen), 'PRD-U-06: kitchen resync при parallel');
    }

    public function test_ord05_mode_instead_только_kitchen_resync(): void
    {
        $this->seedDual(orderId: 203);
        $this->dispatchResync(orderId: 203, flag: new KitchenToBeFlag(KitchenToBeMode::Instead));

        $ticket = $this->tickets->findByOrderId(203);
        $kitchen = $this->kitchens->findByOrderId(203);

        $this->assertCount(1, $ticket->lines(), 'PRD-T-05: ticket resync skip при instead');
        $this->assertSame('Ролл old', $ticket->lines()[0]->name());
        $this->assertCount(2, $this->activeUnits($kitchen), 'PRD-U-06: kitchen resync при instead');
    }

    private function seedDual(int $orderId): void
    {
        $ticket = KitchenTicket::queue($orderId, 2, [
            KitchenTicketLine::snapshot(1, 'Ролл old', 1),
        ]);
        $this->tickets->enqueue($ticket);

        $this->kitchens->save(OrderKitchenView::open(
            $orderId,
            2,
            [new WorkUnitDraft(1, 'Ролл old', WorkUnitClass::Ordinary)],
        ));

        $this->classifyBag->drafts = [
            new WorkUnitDraft(2, 'Суп', WorkUnitClass::Hot),
            new WorkUnitDraft(3, 'Ролл new', WorkUnitClass::Ordinary),
        ];
    }

    private function dispatchResync(int $orderId, KitchenToBeFlag $flag): void
    {
        $event = new OrderLinesChanged(
            orderId: $orderId,
            productionLines: [
                ['product_id' => 2, 'name' => 'Суп', 'quantity' => 2],
                ['product_id' => 3, 'name' => 'Ролл new', 'quantity' => 1],
            ],
            grandTotalKopecks: 200000,
        );

        (new ResyncKitchenTicketOnOrderLinesChanged($this->tickets, $flag))->handle($event);
        (new ResyncKitchenOnOrderLinesChanged(
            $flag,
            $this->kitchens,
            $this->classify,
            $this->resyncKitchen,
        ))->handle($event);
    }

    /**
     * @return list<object>
     */
    private function activeUnits(OrderKitchenView $kitchen): array
    {
        return array_values(array_filter(
            $kitchen->units(),
            static fn ($u): bool => $u->isActive(),
        ));
    }
}
