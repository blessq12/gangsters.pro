<?php

namespace Tests\Application\Production\Kitchen;

use App\Application\Production\Kitchen\Command\ClaimStationUseCase;
use App\Application\Production\Kitchen\Command\MarkWorkUnitCookedUseCase;
use App\Application\Production\Kitchen\Command\MarkWorkUnitPackedUseCase;
use App\Application\Production\Kitchen\Command\OpenKitchenUseCase;
use App\Application\Production\Kitchen\Command\ReleaseStationUseCase;
use App\Application\Production\Kitchen\DTO\ClaimStationDto;
use App\Application\Production\Kitchen\DTO\MarkWorkUnitCookedDto;
use App\Application\Production\Kitchen\DTO\MarkWorkUnitPackedDto;
use App\Application\Production\Kitchen\DTO\OpenKitchenDto;
use App\Application\Production\Kitchen\DTO\ReleaseStationDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Policy\CookDispatchPolicy;
use App\Domain\Core\Production\Policy\CutterDispatchPolicy;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Production\Kitchen\Support\InMemoryOrderKitchenViewRepository;
use Tests\Application\Production\Kitchen\Support\InMemoryStationShiftRepository;

/**
 * Application orchestration кухни to-be.
 * Сценарии: PRD-U-02 (dispatch), PRD-U-03 (cooked), PRD-U-04 (gates/pack), PRD-U-05 (release отдельно).
 * Order status от гейтов здесь НЕ маппится (X-OP-02 / OD-ORDER-MAP OPEN).
 */
final class KitchenUseCasesTest extends TestCase
{
    private InMemoryOrderKitchenViewRepository $kitchens;

    private InMemoryStationShiftRepository $shifts;

    private KitchenFloorOrchestrator $floor;

    private RecordingDomainEventPublisher $events;

    private OrderKitchenViewPresenter $presenter;

    private ImmediateTransactionManager $tx;

    protected function setUp(): void
    {
        $this->kitchens = new InMemoryOrderKitchenViewRepository;
        $this->shifts = new InMemoryStationShiftRepository;
        $this->events = new RecordingDomainEventPublisher(static function (): void {});
        $this->presenter = new OrderKitchenViewPresenter;
        $this->tx = new ImmediateTransactionManager;
        $this->floor = new KitchenFloorOrchestrator(
            $this->kitchens,
            $this->shifts,
            new CookDispatchPolicy,
            new CutterDispatchPolicy,
            $this->events,
        );
    }

    /** PRD-U-02…04: open → claim → cook → cut → pack → AssemblyGate. */
    public function test_prd_u_02_04_open_claim_cook_cut_pack_оркестрация(): void
    {
        $open = new OpenKitchenUseCase(
            $this->kitchens,
            null,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );

        $presented = $open->execute(new OpenKitchenDto(
            orderId: 10,
            branchId: 2,
            drafts: [
                new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
                new WorkUnitDraft(2, 'Ролл2', WorkUnitClass::Ordinary),
            ],
        ));

        $this->assertSame(10, $presented['order_id']);
        $this->assertCount(2, $presented['units']);
        $this->assertSame('waiting', $presented['units'][0]['status']);

        $claim = new ClaimStationUseCase($this->shifts, $this->floor, $this->tx);
        $claim->execute(new ClaimStationDto(2, 1, StationCategory::Ordinary, '77'));
        $claim->execute(new ClaimStationDto(2, 9, StationCategory::Cutter, '88'));

        $view = $this->kitchens->findByOrderId(10);
        $this->assertNotNull($view);
        foreach ($view->units() as $unit) {
            $this->assertSame('assigned', $unit->status()->value);
            $this->assertSame(1, $unit->stationId());
        }

        $cook = new MarkWorkUnitCookedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
        $pack = new MarkWorkUnitPackedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );

        foreach ($view->units() as $unit) {
            $cook->execute(new MarkWorkUnitCookedDto(10, $unit->id(), 1));
        }

        $afterCook = $this->kitchens->findByOrderId(10);
        $this->assertTrue($afterCook->isCuttingGateOpen(), 'PRD-U-04: CuttingGate после Ordinary cooked');
        foreach ($afterCook->units() as $unit) {
            $this->assertSame('cutting', $unit->status()->value);
        }

        foreach ($afterCook->units() as $unit) {
            $pack->execute(new MarkWorkUnitPackedDto(10, $unit->id(), 9));
        }

        $done = $this->kitchens->findByOrderId(10);
        $this->assertTrue($done->isAssemblyGateOpen(), 'PRD-U-04: AssemblyGate после packed');
        foreach ($done->units() as $unit) {
            $this->assertSame('packed', $unit->status()->value);
        }
    }

    /**
     * PRD-U-02…04 + hot catch-up: CuttingGate без ожидания Hot; Hot догоняет → pack всех → Assembly.
     * Order status не трогаем.
     */
    public function test_prd_u_02_04_ordinary_hot_gate_без_ожидания_hot(): void
    {
        $open = new OpenKitchenUseCase(
            $this->kitchens,
            null,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
        $open->execute(new OpenKitchenDto(
            orderId: 40,
            branchId: 2,
            drafts: [
                new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
                new WorkUnitDraft(9, 'Мисо', WorkUnitClass::Hot),
            ],
        ));

        $claim = new ClaimStationUseCase($this->shifts, $this->floor, $this->tx);
        $claim->execute(new ClaimStationDto(2, 1, StationCategory::Ordinary, '77'));
        $claim->execute(new ClaimStationDto(2, 2, StationCategory::Hot, '78'));
        $claim->execute(new ClaimStationDto(2, 9, StationCategory::Cutter, '88'));

        $cook = new MarkWorkUnitCookedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
        $pack = new MarkWorkUnitPackedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );

        $view = $this->kitchens->findByOrderId(40);
        $ordinary = null;
        $hot = null;
        foreach ($view->units() as $unit) {
            if ($unit->class() === WorkUnitClass::Ordinary) {
                $ordinary = $unit;
            }
            if ($unit->class() === WorkUnitClass::Hot) {
                $hot = $unit;
            }
        }
        $this->assertNotNull($ordinary);
        $this->assertNotNull($hot);
        $this->assertSame('assigned', $ordinary->status()->value);
        $this->assertSame('assigned', $hot->status()->value);

        $cook->execute(new MarkWorkUnitCookedDto(40, $ordinary->id(), 1));

        $afterOrdinary = $this->kitchens->findByOrderId(40);
        $this->assertTrue(
            $afterOrdinary->isCuttingGateOpen(),
            'PRD-U-04: CuttingGate открыт, Hot ещё не Cooked',
        );
        $this->assertFalse($afterOrdinary->isAssemblyGateOpen());
        $this->assertSame('cutting', $afterOrdinary->unitById($ordinary->id())->status()->value);
        $this->assertSame('assigned', $afterOrdinary->unitById($hot->id())->status()->value);

        $cook->execute(new MarkWorkUnitCookedDto(40, $hot->id(), 2));
        $afterHot = $this->kitchens->findByOrderId(40);
        // Cutter занят Ordinary Cutting → Hot Cooked ждёт refill (пример 4 / D-CUT)
        $this->assertSame('cooked', $afterHot->unitById($hot->id())->status()->value);

        $pack->execute(new MarkWorkUnitPackedDto(40, $ordinary->id(), 9));
        $afterPackOrd = $this->kitchens->findByOrderId(40);
        $this->assertSame(
            'cutting',
            $afterPackOrd->unitById($hot->id())->status()->value,
            'PRD-U-04: после pack Ordinary Hot догоняет на Cutter',
        );

        $pack->execute(new MarkWorkUnitPackedDto(40, $hot->id(), 9));

        $done = $this->kitchens->findByOrderId(40);
        $this->assertTrue($done->isAssemblyGateOpen());
        foreach ($done->units() as $unit) {
            $this->assertSame('packed', $unit->status()->value);
        }
    }

    /**
     * NEG-02 (UC/floor): hot-only заказ — после Cooked CuttingGate закрыт;
     * claim cutter + onAfterCookProgress не переводит Hot в Cutting.
     */
    public function test_neg02_hot_only_cutting_gate_закрыт_cutter_не_режет(): void
    {
        $open = new OpenKitchenUseCase(
            $this->kitchens,
            null,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
        $open->execute(new OpenKitchenDto(
            orderId: 50,
            branchId: 2,
            drafts: [
                new WorkUnitDraft(9, 'Мисо', WorkUnitClass::Hot),
            ],
        ));

        $claim = new ClaimStationUseCase($this->shifts, $this->floor, $this->tx);
        $claim->execute(new ClaimStationDto(2, 2, StationCategory::Hot, '78'));
        $claim->execute(new ClaimStationDto(2, 9, StationCategory::Cutter, '88'));

        $view = $this->kitchens->findByOrderId(50);
        $hot = $view->units()[0];
        $this->assertSame('assigned', $hot->status()->value);

        (new MarkWorkUnitCookedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        ))->execute(new MarkWorkUnitCookedDto(50, $hot->id(), 2));

        $after = $this->kitchens->findByOrderId(50);
        $this->assertFalse(
            $after->isCuttingGateOpen(),
            'NEG-02: hot-only не открывает CuttingGate',
        );
        $this->assertSame(
            'cooked',
            $after->units()[0]->status()->value,
            'NEG-02: cutter refill не режет без гейта',
        );
        $this->assertFalse($after->isAssemblyGateOpen());
    }

    /** PRD-U-05: release → автовозврат Assigned→Waiting; Cooked не откатывается. */
    public function test_prd_u_05_release_cook_station_автовозврат_и_раздача(): void
    {
        $open = new OpenKitchenUseCase(
            $this->kitchens,
            null,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
        $open->execute(new OpenKitchenDto(
            orderId: 11,
            branchId: 2,
            drafts: [
                new WorkUnitDraft(1, 'A', WorkUnitClass::Ordinary),
                new WorkUnitDraft(2, 'B', WorkUnitClass::Ordinary),
                new WorkUnitDraft(3, 'C', WorkUnitClass::Ordinary),
                new WorkUnitDraft(4, 'D', WorkUnitClass::Ordinary),
            ],
        ));

        $claim = new ClaimStationUseCase($this->shifts, $this->floor, $this->tx);
        $claim->execute(new ClaimStationDto(2, 1, StationCategory::Ordinary, '1'));

        $view = $this->kitchens->findByOrderId(11);
        $this->assertSame(4, $view->assignedCountOnStation(1));

        $first = $view->units()[0];
        (new MarkWorkUnitCookedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        ))->execute(new MarkWorkUnitCookedDto(11, $first->id(), 1));

        $release = new ReleaseStationUseCase($this->shifts, $this->floor, $this->tx);
        $release->execute(new ReleaseStationDto(2, 1));

        // станции нет — единицы Waiting после leave без повторной сессии
        $after = $this->kitchens->findByOrderId(11);
        $waiting = 0;
        foreach ($after->units() as $unit) {
            if ($unit->status()->value === 'waiting') {
                $waiting++;
            }
        }
        $this->assertSame(3, $waiting);
        $this->assertSame('cooked', $after->unitById($first->id())->status()->value);
    }
}
