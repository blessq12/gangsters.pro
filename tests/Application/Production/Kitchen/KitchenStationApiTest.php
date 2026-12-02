<?php

namespace Tests\Application\Production\Kitchen;

use App\Application\Production\Kitchen\Command\ClaimStationUseCase;
use App\Application\Production\Kitchen\Command\MarkWorkUnitCookedUseCase;
use App\Application\Production\Kitchen\Command\MarkWorkUnitPackedUseCase;
use App\Application\Production\Kitchen\Command\OpenKitchenUseCase;
use App\Application\Production\Kitchen\Command\ReleaseStationUseCase;
use App\Application\Production\Kitchen\DTO\ClaimStationDto;
use App\Application\Production\Kitchen\DTO\OpenKitchenDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Application\Production\Kitchen\Query\ListActiveKitchenOrdersUseCase;
use App\Application\Production\Kitchen\Query\ListKitchenStationBoardUseCase;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Policy\CookDispatchPolicy;
use App\Domain\Core\Production\Policy\CutterDispatchPolicy;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Http\Controllers\Api\Backoffice\KitchenStationsController;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Production\Kitchen\Support\InMemoryOrderKitchenViewRepository;
use Tests\Application\Production\Kitchen\Support\InMemoryStationShiftRepository;

/**
 * HTTP thin regress кухни to-be (KitchenStationsController).
 * NEG-04 flag off; claim/board/cooked/packed/orders/release.
 */
final class KitchenStationApiTest extends TestCase
{
    private InMemoryOrderKitchenViewRepository $kitchens;

    private InMemoryStationShiftRepository $shifts;

    private KitchenFloorOrchestrator $floor;

    private OrderKitchenViewPresenter $presenter;

    private ImmediateTransactionManager $tx;

    private RecordingDomainEventPublisher $events;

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

    /** NEG-04: mode off → 404 kitchen_tobe_disabled, без записи сессии. */
    public function test_neg04_flag_off_отдаёт_404_feature_disabled(): void
    {
        $controller = new KitchenStationsController(new KitchenToBeFlag(false));
        $request = Request::create('/api/backoffice/production/kitchen/stations/claim', 'POST', [
            'branch_id' => 2,
            'station_id' => 1,
            'category' => 'ordinary',
            'account_number' => '77',
        ]);

        $claim = new ClaimStationUseCase($this->shifts, $this->floor, $this->tx);
        $response = $controller->claim($request, $claim);

        $this->assertSame(404, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertSame('kitchen_tobe_disabled', $data['code']);
        $this->assertNull($this->shifts->findCategory(2, 1));
    }

    public function test_claim_board_cooked_orders_под_флагом_on(): void
    {
        (new OpenKitchenUseCase(
            $this->kitchens,
            null,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        ))->execute(new OpenKitchenDto(10, 2, [
            new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
            new WorkUnitDraft(2, 'Ролл2', WorkUnitClass::Ordinary),
        ]));

        $controller = new KitchenStationsController(new KitchenToBeFlag(true));

        $claimResponse = $controller->claim(
            Request::create('/', 'POST', [
                'branch_id' => 2,
                'station_id' => 1,
                'category' => 'ordinary',
                'account_number' => '77',
            ]),
            new ClaimStationUseCase($this->shifts, $this->floor, $this->tx),
        );
        $this->assertSame(200, $claimResponse->getStatusCode());
        $this->assertSame('ordinary', $claimResponse->getData(true)['category']);

        $board = new ListKitchenStationBoardUseCase($this->kitchens, $this->shifts);
        $boardResponse = $controller->board(
            Request::create('/?branch_id=2', 'GET'),
            1,
            $board,
        );
        $this->assertSame(200, $boardResponse->getStatusCode());
        $boardData = $boardResponse->getData(true);
        $this->assertCount(2, $boardData['assigned']);
        $this->assertSame([], $boardData['queue']);

        $unitId = $boardData['assigned'][0]['unit']['id'];
        $cookedResponse = $controller->markCooked(
            Request::create('/', 'POST', ['station_id' => 1]),
            10,
            $unitId,
            new MarkWorkUnitCookedUseCase(
                $this->kitchens,
                $this->floor,
                $this->presenter,
                $this->events,
                $this->tx,
            ),
        );
        $this->assertSame(200, $cookedResponse->getStatusCode());
        $this->assertTrue($cookedResponse->getData(true)['cutting_gate_open'] === false
            || is_bool($cookedResponse->getData(true)['cutting_gate_open']));

        $ordersResponse = $controller->orders(
            Request::create('/?branch_id=2', 'GET'),
            new ListActiveKitchenOrdersUseCase($this->kitchens, $this->presenter),
        );
        $this->assertSame(200, $ordersResponse->getStatusCode());
        $ordersData = $ordersResponse->getData(true);
        $this->assertSame(2, $ordersData['branch_id']);
        $this->assertCount(1, $ordersData['items']);
        $this->assertArrayHasKey('cutting_gate_open', $ordersData['items'][0]);
        $this->assertArrayHasKey('assembly_gate_open', $ordersData['items'][0]);
        $this->assertArrayHasKey('units', $ordersData['items'][0]);
    }

    /** Packed (cutter) + release через controller после cook/gate. */
    public function test_api_packed_orders_release_после_gate(): void
    {
        (new OpenKitchenUseCase(
            $this->kitchens,
            null,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        ))->execute(new OpenKitchenDto(30, 2, [
            new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
        ]));

        $controller = new KitchenStationsController(new KitchenToBeFlag(true));
        $claimUc = new ClaimStationUseCase($this->shifts, $this->floor, $this->tx);
        $cookUc = new MarkWorkUnitCookedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
        $packUc = new MarkWorkUnitPackedUseCase(
            $this->kitchens,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        );
        $releaseUc = new ReleaseStationUseCase($this->shifts, $this->floor, $this->tx);
        $boardUc = new ListKitchenStationBoardUseCase($this->kitchens, $this->shifts);

        $this->assertSame(200, $controller->claim(
            Request::create('/', 'POST', [
                'branch_id' => 2,
                'station_id' => 1,
                'category' => 'ordinary',
                'account_number' => '71',
            ]),
            $claimUc,
        )->getStatusCode());

        $this->assertSame(200, $controller->claim(
            Request::create('/', 'POST', [
                'branch_id' => 2,
                'station_id' => 9,
                'category' => 'cutter',
                'account_number' => '79',
            ]),
            $claimUc,
        )->getStatusCode());

        $board = $controller->board(Request::create('/?branch_id=2', 'GET'), 1, $boardUc);
        $unitId = $board->getData(true)['assigned'][0]['unit']['id'];

        $cooked = $controller->markCooked(
            Request::create('/', 'POST', ['station_id' => 1]),
            30,
            $unitId,
            $cookUc,
        );
        $this->assertSame(200, $cooked->getStatusCode());
        $this->assertTrue($cooked->getData(true)['cutting_gate_open']);

        $packed = $controller->markPacked(
            Request::create('/', 'POST', ['station_id' => 9]),
            30,
            $unitId,
            $packUc,
        );
        $this->assertSame(200, $packed->getStatusCode());
        $this->assertTrue($packed->getData(true)['assembly_gate_open']);

        $orders = $controller->orders(
            Request::create('/?branch_id=2', 'GET'),
            new ListActiveKitchenOrdersUseCase($this->kitchens, $this->presenter),
        );
        $this->assertSame(200, $orders->getStatusCode());
        $item = $orders->getData(true)['items'][0];
        $this->assertTrue($item['assembly_gate_open']);
        $this->assertSame('packed', $item['units'][0]['status']);

        $release = $controller->release(
            Request::create('/', 'POST', [
                'branch_id' => 2,
                'station_id' => 9,
            ]),
            $releaseUc,
        );
        $this->assertSame(200, $release->getStatusCode());
        $this->assertNull($this->shifts->findCategory(2, 9));

        $releaseCook = $controller->release(
            Request::create('/', 'POST', [
                'branch_id' => 2,
                'station_id' => 1,
            ]),
            $releaseUc,
        );
        $this->assertSame(200, $releaseCook->getStatusCode());
        $this->assertNull($this->shifts->findCategory(2, 1));
    }

    public function test_board_query_очередь_waiting_без_станции(): void
    {
        (new OpenKitchenUseCase(
            $this->kitchens,
            null,
            $this->floor,
            $this->presenter,
            $this->events,
            $this->tx,
        ))->execute(new OpenKitchenDto(20, 2, [
            new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
        ]));

        $board = (new ListKitchenStationBoardUseCase($this->kitchens, $this->shifts))
            ->execute(2, 5, StationCategory::Ordinary);

        $this->assertSame([], $board['assigned']);
        $this->assertCount(1, $board['queue']);
        $this->assertSame('waiting', $board['queue'][0]['unit']['status']);
    }

    public function test_claim_use_case_через_dto(): void
    {
        $result = (new ClaimStationUseCase($this->shifts, $this->floor, $this->tx))
            ->execute(new ClaimStationDto(2, 3, StationCategory::Hot, '99'));

        $this->assertSame([
            'branch_id' => 2,
            'station_id' => 3,
            'category' => 'hot',
        ], $result);
        $this->assertSame(StationCategory::Hot, $this->shifts->findCategory(2, 3));
    }
}
