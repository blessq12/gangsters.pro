<?php

namespace Tests\Infrastructure\Production;

use App\Domain\Core\Order\Event\OrderConfirmed;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\WorkUnitCooked;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use App\Domain\Supporting\Warehouse\Port\KitchenTicketSnapshotPort;
use App\Domain\Supporting\Warehouse\Port\ProductRecipeSnapshotPort;
use App\Domain\Supporting\Warehouse\Repository\IngredientRepository;
use App\Domain\Supporting\Warehouse\Repository\StockLevelRepository;
use App\Domain\Supporting\Warehouse\Repository\StockWriteOffRepository;
use App\Infrastructure\Production\Listener\CreateKitchenTicketOnOrderConfirmed;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use App\Infrastructure\Production\Support\KitchenToBeMode;
use App\Infrastructure\Warehouse\Listener\WriteOffStockOnKitchenTicketCompleted;
use App\Infrastructure\Warehouse\Listener\WriteOffStockOnWorkUnitCooked;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\InMemoryKitchenTicketRepository;
use Tests\Application\Production\Kitchen\Support\InMemoryOrderKitchenViewRepository;

final class KitchenCutoverFlagTest extends TestCase
{
    public function test_режимы_нормализация_и_матрица(): void
    {
        $off = new KitchenToBeFlag(KitchenToBeMode::Off);
        $this->assertTrue($off->isOff());
        $this->assertTrue($off->runsTicketFlow());
        $this->assertFalse($off->runsTobeFlow());
        $this->assertTrue($off->writeOffOnTicketCompleted());
        $this->assertFalse($off->writeOffOnUnitCooked());
        $this->assertFalse($off->insteadBlockedByOrderMap());

        $parallel = new KitchenToBeFlag('parallel');
        $this->assertTrue($parallel->isParallel());
        $this->assertTrue($parallel->runsTicketFlow());
        $this->assertTrue($parallel->runsTobeFlow());
        $this->assertTrue($parallel->writeOffOnTicketCompleted());
        $this->assertTrue($parallel->writeOffOnUnitCooked());
        $this->assertTrue($parallel->enabled());

        $legacyTrue = new KitchenToBeFlag(true);
        $this->assertSame(KitchenToBeMode::Parallel, $legacyTrue->mode());

        $instead = new KitchenToBeFlag(KitchenToBeMode::Instead);
        $this->assertTrue($instead->isInstead());
        $this->assertFalse($instead->runsTicketFlow());
        $this->assertTrue($instead->runsTobeFlow());
        $this->assertFalse($instead->writeOffOnTicketCompleted());
        $this->assertTrue($instead->writeOffOnUnitCooked());
        $this->assertTrue($instead->insteadBlockedByOrderMap());
    }

    public function test_instead_не_создаёт_ticket(): void
    {
        $tickets = new InMemoryKitchenTicketRepository;
        $listener = new CreateKitchenTicketOnOrderConfirmed(
            $tickets,
            new KitchenToBeFlag(KitchenToBeMode::Instead),
        );

        $listener->handle(new OrderConfirmed(
            orderId: 50,
            branchId: 2,
            amountKopecks: 1000,
            paymentMethod: 'cash',
            changeFromRubles: null,
            productionLines: [
                ['product_id' => 1, 'name' => 'Ролл', 'quantity' => 1],
            ],
        ));

        $this->assertNull($tickets->findByOrderId(50));
    }

    public function test_parallel_создаёт_ticket(): void
    {
        $tickets = new InMemoryKitchenTicketRepository;
        $listener = new CreateKitchenTicketOnOrderConfirmed(
            $tickets,
            new KitchenToBeFlag(KitchenToBeMode::Parallel),
        );

        $listener->handle(new OrderConfirmed(
            orderId: 51,
            branchId: 2,
            amountKopecks: 1000,
            paymentMethod: 'cash',
            changeFromRubles: null,
            productionLines: [
                ['product_id' => 1, 'name' => 'Ролл', 'quantity' => 1],
            ],
        ));

        $this->assertInstanceOf(KitchenTicket::class, $tickets->findByOrderId(51));
    }

    public function test_instead_скипает_ticket_write_off_и_не_дергает_recipes(): void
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

        $ticketsPort = new class implements KitchenTicketSnapshotPort
        {
            public function findCompletedTicket(int $ticketId, int $orderId): ?array
            {
                return [
                    'branch_id' => 2,
                    'lines' => [['entry_id' => 1, 'quantity' => 1]],
                ];
            }
        };

        $listener = new WriteOffStockOnKitchenTicketCompleted(
            $ticketsPort,
            $recipes,
            $this->createStub(IngredientRepository::class),
            $this->createStub(StockLevelRepository::class),
            $this->createStub(StockWriteOffRepository::class),
            new KitchenToBeFlag(KitchenToBeMode::Instead),
        );

        $listener->handle(new KitchenTicketCompleted(
            orderId: 51,
            ticketId: 9,
            completedAt: new DateTimeImmutable('2026-12-02T12:00:00Z'),
        ));

        $this->assertFalse($called);
    }

    public function test_instead_unit_write_off_не_скипается_по_флагу(): void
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

        $kitchens = new InMemoryOrderKitchenViewRepository;
        // view отсутствует → early return после flag check, но recipes не должны вызываться без view.
        // Для проверки flag path: OFF не зовёт; INSTEAD проходит flag и ищет view.
        $listenerOff = new WriteOffStockOnWorkUnitCooked(
            new KitchenToBeFlag(KitchenToBeMode::Off),
            $kitchens,
            $recipes,
            $this->createStub(IngredientRepository::class),
            $this->createStub(StockLevelRepository::class),
            $this->createStub(StockWriteOffRepository::class),
        );
        $listenerOff->handle(new WorkUnitCooked(1, 'u1', 5));
        $this->assertFalse($called);

        // INSTEAD: flag пропускает, view null → recipes не зовутся (нет ветки), called остаётся false.
        // Создадим заказ-кухню чтобы recipes вызвались.
        $ticket = KitchenTicket::queue(70, 2, [KitchenTicketLine::snapshot(5, 'Ролл', 1)]);
        unset($ticket);

        $open = \App\Domain\Core\Production\Entity\OrderKitchenView::open(
            70,
            2,
            [new \App\Domain\Core\Production\ValueObject\WorkUnitDraft(5, 'Ролл', \App\Domain\Core\Production\Enum\WorkUnitClass::Ordinary)],
        );
        $kitchens->save($open);

        $listenerInstead = new WriteOffStockOnWorkUnitCooked(
            new KitchenToBeFlag(KitchenToBeMode::Instead),
            $kitchens,
            $recipes,
            $this->createStub(IngredientRepository::class),
            $this->createStub(StockLevelRepository::class),
            $this->createStub(StockWriteOffRepository::class),
        );
        $listenerInstead->handle(new WorkUnitCooked(70, 'u1', 5));
        $this->assertTrue($called);
    }
}
