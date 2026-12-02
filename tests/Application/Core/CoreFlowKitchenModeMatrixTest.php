<?php

namespace Tests\Application\Core;

use App\Application\Production\Kitchen\Command\OpenKitchenUseCase;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Application\Production\Kitchen\Presenter\OrderKitchenViewPresenter;
use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Port\KitchenClassifyPort;
use App\Domain\Core\Production\Policy\CookDispatchPolicy;
use App\Domain\Core\Production\Policy\CutterDispatchPolicy;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Infrastructure\Production\Listener\CreateKitchenTicketOnOrderConfirmed;
use App\Infrastructure\Production\Listener\OpenKitchenOnOrderConfirmed;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use App\Infrastructure\Production\Support\KitchenToBeMode;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;
use Tests\Application\Core\Support\InMemoryKitchenTicketRepository;
use Tests\Application\Core\Support\RecordingDomainEventPublisher;
use Tests\Application\Production\Kitchen\Support\InMemoryOrderKitchenViewRepository;
use Tests\Application\Production\Kitchen\Support\InMemoryStationShiftRepository;

/**
 * X-OP-01 / ORD-03 / PRD-T-01: confirm → ticket ± kitchen open по mode.
 * Order status path от ticket (gates не маппятся) — здесь не строится INSTEAD Delivery.
 */
final class CoreFlowKitchenModeMatrixTest extends TestCase
{
    private InMemoryKitchenTicketRepository $tickets;

    private InMemoryOrderKitchenViewRepository $kitchens;

    private OpenKitchenUseCase $openKitchen;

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
        $classify = new class implements KitchenClassifyPort
        {
            public function expandAndClassify(int $orderId, int $branchId): array
            {
                // classify-able фикстура: ordinary roll (не UNKNOWN)
                return [new WorkUnitDraft(1, 'Ролл Филадельфия', WorkUnitClass::Ordinary)];
            }
        };
        $this->openKitchen = new OpenKitchenUseCase(
            $this->kitchens,
            $classify,
            $floor,
            new OrderKitchenViewPresenter,
            $events,
            new ImmediateTransactionManager,
        );
    }

    public function test_mode_off_confirm_создаёт_ticket_без_kitchen(): void
    {
        $flag = new KitchenToBeFlag(KitchenToBeMode::Off);
        $this->dispatchConfirm(orderId: 101, flag: $flag);

        $this->assertNotNull($this->tickets->findByOrderId(101), 'PRD-T-01: ticket при off');
        $this->assertNull($this->kitchens->findByOrderId(101), 'to-be kitchen не открыт при off');
        $this->assertTrue($flag->runsTicketFlow());
        $this->assertFalse($flag->runsTobeFlow());
    }

    /** X-OP-01 parallel: оба контура живы после confirm (без claim→pack — T6). */
    public function test_mode_parallel_confirm_создаёт_ticket_и_kitchen(): void
    {
        $flag = new KitchenToBeFlag(KitchenToBeMode::Parallel);
        $this->dispatchConfirm(orderId: 102, flag: $flag);

        $ticket = $this->tickets->findByOrderId(102);
        $kitchen = $this->kitchens->findByOrderId(102);

        $this->assertNotNull($ticket, 'PRD-T-01: ticket при parallel');
        $this->assertNotNull($kitchen, 'X-OP-01: kitchen open при parallel');
        $this->assertCount(1, $ticket->lines(), 'X-OP-01 hint: ticket snapshot линии');
        $this->assertSame(2, $kitchen->branchId());
        $this->assertCount(1, $kitchen->units(), 'X-OP-01 hint: kitchen units из classify');
        $this->assertTrue($flag->runsTicketFlow());
        $this->assertTrue($flag->runsTobeFlow());
        // Order status path остаётся ticket-based: гейты не трогаем / не маппим в этом тесте.
        $this->assertFalse($kitchen->isCuttingGateOpen());
        $this->assertFalse($kitchen->isAssemblyGateOpen());
    }

    public function test_mode_instead_confirm_только_kitchen_без_ticket(): void
    {
        // Не happy Delivery: только матрица create (вместо ticket).
        $flag = new KitchenToBeFlag(KitchenToBeMode::Instead);
        $this->dispatchConfirm(orderId: 103, flag: $flag);

        $this->assertNull($this->tickets->findByOrderId(103));
        $this->assertNotNull($this->kitchens->findByOrderId(103));
        $this->assertTrue($flag->insteadBlockedByOrderMap());
    }

    private function dispatchConfirm(int $orderId, KitchenToBeFlag $flag): void
    {
        $event = new OrderConfirmed(
            orderId: $orderId,
            branchId: 2,
            amountKopecks: 150000,
            paymentMethod: 'cash',
            changeFromRubles: null,
            productionLines: [
                ['product_id' => 1, 'name' => 'Ролл Филадельфия', 'quantity' => 1],
            ],
        );

        (new CreateKitchenTicketOnOrderConfirmed($this->tickets, $flag))->handle($event);
        (new OpenKitchenOnOrderConfirmed($flag, $this->openKitchen))->handle($event);
    }
}
