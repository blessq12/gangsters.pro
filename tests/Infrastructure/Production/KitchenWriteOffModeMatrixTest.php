<?php

namespace Tests\Infrastructure\Production;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Event\KitchenTicketCompleted;
use App\Domain\Core\Production\Event\WorkUnitCooked;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Domain\Supporting\Warehouse\Port\KitchenTicketSnapshotPort;
use App\Domain\Supporting\Warehouse\Port\ProductRecipeSnapshotPort;
use App\Domain\Supporting\Warehouse\Repository\IngredientRepository;
use App\Domain\Supporting\Warehouse\Repository\StockLevelRepository;
use App\Domain\Supporting\Warehouse\Repository\StockWriteOffRepository;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use App\Infrastructure\Production\Support\KitchenToBeMode;
use App\Infrastructure\Warehouse\Listener\WriteOffStockOnKitchenTicketCompleted;
use App\Infrastructure\Warehouse\Listener\WriteOffStockOnWorkUnitCooked;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Production\Kitchen\Support\InMemoryOrderKitchenViewRepository;

/**
 * X-PW-01 / NEG-03: якоря списания по KITCHEN_TOBE_MODE.
 * Spy = вызовы ProductRecipeSnapshotPort::resolveNeeds (вход в WO-пайплайн).
 * Parallel double-write фиксируем как факт поведения, не как баг теста.
 */
final class KitchenWriteOffModeMatrixTest extends TestCase
{
    private InMemoryOrderKitchenViewRepository $kitchens;

    private KitchenTicketSnapshotPort $ticketSnapshot;

    protected function setUp(): void
    {
        $this->kitchens = new InMemoryOrderKitchenViewRepository;
        $this->kitchens->save(OrderKitchenView::open(
            80,
            2,
            [new WorkUnitDraft(5, 'Ролл', WorkUnitClass::Ordinary)],
        ));

        $this->ticketSnapshot = new class implements KitchenTicketSnapshotPort
        {
            public function findCompletedTicket(int $ticketId, int $orderId): ?array
            {
                return [
                    'branch_id' => 2,
                    'lines' => [['entry_id' => 5, 'quantity' => 1]],
                ];
            }
        };
    }

    public function test_x_pw_01_mode_off_только_ticket_wo(): void
    {
        $counts = $this->fireBothAnchors(new KitchenToBeFlag(KitchenToBeMode::Off));

        $this->assertSame(1, $counts['ticket'], 'off: WO от KitchenTicketCompleted');
        $this->assertSame(0, $counts['unit'], 'off: unit cooked WO skip (NEG-03 matrix)');
    }

    public function test_x_pw_01_mode_parallel_оба_якоря_double_write(): void
    {
        $counts = $this->fireBothAnchors(new KitchenToBeFlag(KitchenToBeMode::Parallel));

        // NEG-03: parallel double-write — факт cutover, не flaky.
        $this->assertSame(1, $counts['ticket'], 'parallel: ticket WO');
        $this->assertSame(1, $counts['unit'], 'parallel: unit WO → double-write риск');
    }

    public function test_x_pw_01_mode_instead_только_unit_wo(): void
    {
        $counts = $this->fireBothAnchors(new KitchenToBeFlag(KitchenToBeMode::Instead));

        $this->assertSame(0, $counts['ticket'], 'instead: ticket WO skip');
        $this->assertSame(1, $counts['unit'], 'instead: только WorkUnitCooked');
    }

    /**
     * @return array{ticket: int, unit: int}
     */
    private function fireBothAnchors(KitchenToBeFlag $flag): array
    {
        $ticketCalls = 0;
        $unitCalls = 0;

        $ticketRecipes = $this->countingRecipes($ticketCalls);
        $unitRecipes = $this->countingRecipes($unitCalls);

        $ticketListener = new WriteOffStockOnKitchenTicketCompleted(
            $this->ticketSnapshot,
            $ticketRecipes,
            $this->createStub(IngredientRepository::class),
            $this->createStub(StockLevelRepository::class),
            $this->createStub(StockWriteOffRepository::class),
            $flag,
        );
        $unitListener = new WriteOffStockOnWorkUnitCooked(
            $flag,
            $this->kitchens,
            $unitRecipes,
            $this->createStub(IngredientRepository::class),
            $this->createStub(StockLevelRepository::class),
            $this->createStub(StockWriteOffRepository::class),
        );

        $ticketListener->handle(new KitchenTicketCompleted(
            orderId: 80,
            ticketId: 1,
            completedAt: new DateTimeImmutable('2026-12-02T12:00:00Z'),
        ));
        $unitListener->handle(new WorkUnitCooked(80, 'u1', 5));

        return ['ticket' => $ticketCalls, 'unit' => $unitCalls];
    }

    /**
     * @param-out int $counter
     */
    private function countingRecipes(int &$counter): ProductRecipeSnapshotPort
    {
        return new class($counter) implements ProductRecipeSnapshotPort
        {
            public function __construct(private int &$counter) {}

            public function resolveNeeds(int $branchId, array $lines): array
            {
                $this->counter++;

                return [];
            }
        };
    }
}
