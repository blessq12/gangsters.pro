<?php

namespace Tests\Domain\Production\Kitchen;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\Event\AssemblyGateOpened;
use App\Domain\Core\Production\Event\BatchAssigned;
use App\Domain\Core\Production\Event\CuttingGateOpened;
use App\Domain\Core\Production\Event\KitchenOrderOpened;
use App\Domain\Core\Production\Event\StationLeftUnitsReturned;
use App\Domain\Core\Production\Event\WorkUnitCooked;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use PHPUnit\Framework\TestCase;

final class OrderKitchenViewTest extends TestCase
{
    public function test_открытие_из_drafts_с_классом(): void
    {
        $view = OrderKitchenView::open(10, 2, [
            new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
            new WorkUnitDraft(2, 'Суп', WorkUnitClass::Hot),
        ]);

        $this->assertCount(2, $view->units());
        $this->assertSame(WorkUnitStatus::Waiting, $view->units()[0]->status());
        $this->assertSame(WorkUnitClass::Ordinary, $view->units()[0]->class());
        $this->assertSame(WorkUnitClass::Hot, $view->units()[1]->class());
        $this->assertFalse($view->isCuttingGateOpen());

        $events = $view->pullDomainEvents();
        $this->assertInstanceOf(KitchenOrderOpened::class, $events[0]);
    }

    public function test_assign_и_cooked_на_своей_станции(): void
    {
        $view = $this->viewWithOrdinary(2);
        $view->pullDomainEvents();
        $ids = [$view->units()[0]->id(), $view->units()[1]->id()];

        $view->assignBatch($ids, 5, StationCategory::Ordinary, 'b1');
        $this->assertSame(WorkUnitStatus::Assigned, $view->unitById($ids[0])->status());
        $this->assertSame(5, $view->unitById($ids[0])->stationId());

        $view->markCooked($ids[0], 5);
        $this->assertSame(WorkUnitStatus::Cooked, $view->unitById($ids[0])->status());

        $events = $view->pullDomainEvents();
        $this->assertInstanceOf(BatchAssigned::class, $events[0]);
        $this->assertInstanceOf(WorkUnitCooked::class, $events[1]);
    }

    public function test_cooked_чужой_станцией_запрещён(): void
    {
        $view = $this->viewWithOrdinary(1);
        $id = $view->units()[0]->id();
        $view->assignBatch([$id], 5, StationCategory::Ordinary, 'b1');
        $view->pullDomainEvents();

        $this->expectException(\LogicException::class);
        $view->markCooked($id, 99);
    }

    public function test_автовозврат_assigned_в_waiting(): void
    {
        $view = $this->viewWithOrdinary(2);
        $ids = [$view->units()[0]->id(), $view->units()[1]->id()];
        $view->assignBatch($ids, 5, StationCategory::Ordinary, 'b1');
        $view->markCooked($ids[0], 5);
        $view->pullDomainEvents();

        $view->returnAssignedFromStation(5);

        $this->assertSame(WorkUnitStatus::Cooked, $view->unitById($ids[0])->status());
        $this->assertSame(WorkUnitStatus::Waiting, $view->unitById($ids[1])->status());
        $this->assertNull($view->unitById($ids[1])->stationId());

        $events = $view->pullDomainEvents();
        $this->assertInstanceOf(StationLeftUnitsReturned::class, $events[0]);
        $this->assertSame([$ids[1]], $events[0]->unitIds);
    }

    public function test_cutting_gate_после_всех_ordinary_cooked_hot_не_блокирует(): void
    {
        $view = OrderKitchenView::open(10, 2, [
            new WorkUnitDraft(1, 'Ролл', WorkUnitClass::Ordinary),
            new WorkUnitDraft(2, 'Суп', WorkUnitClass::Hot),
        ]);
        $ord = $view->units()[0]->id();
        $hot = $view->units()[1]->id();

        $view->assignBatch([$ord], 1, StationCategory::Ordinary, 'bo');
        $view->assignBatch([$hot], 2, StationCategory::Hot, 'bh');
        $view->markCooked($ord, 1);

        $this->assertTrue($view->isCuttingGateOpen());
        $this->assertSame(WorkUnitStatus::Assigned, $view->unitById($hot)->status());

        $events = $view->pullDomainEvents();
        $types = array_map(static fn (object $e): string => $e::class, $events);
        $this->assertContains(CuttingGateOpened::class, $types);
    }

    public function test_нарезка_запрещена_до_гейта(): void
    {
        $view = $this->viewWithOrdinary(2);
        $a = $view->units()[0]->id();
        $view->assignBatch([$a], 1, StationCategory::Ordinary, 'b1');
        $view->markCooked($a, 1);

        $this->assertFalse($view->isCuttingGateOpen());

        $this->expectException(\LogicException::class);
        $view->startCutting($a, 9);
    }

    public function test_cutting_и_assembly_gate(): void
    {
        $view = $this->viewWithOrdinary(1);
        $id = $view->units()[0]->id();
        $view->assignBatch([$id], 1, StationCategory::Ordinary, 'b1');
        $view->markCooked($id, 1);
        $this->assertTrue($view->isCuttingGateOpen());

        $view->startCutting($id, 9);
        $this->assertSame(WorkUnitStatus::Cutting, $view->unitById($id)->status());

        $view->markPacked($id, 9);
        $this->assertSame(WorkUnitStatus::Packed, $view->unitById($id)->status());
        $this->assertTrue($view->isAssemblyGateOpen());

        $events = $view->pullDomainEvents();
        $types = array_map(static fn (object $e): string => $e::class, $events);
        $this->assertContains(AssemblyGateOpened::class, $types);
    }

    public function test_packed_чужим_cutter_запрещён(): void
    {
        $view = $this->viewWithOrdinary(1);
        $id = $view->units()[0]->id();
        $view->assignBatch([$id], 1, StationCategory::Ordinary, 'b1');
        $view->markCooked($id, 1);
        $view->startCutting($id, 9);

        $this->expectException(\LogicException::class);
        $view->markPacked($id, 8);
    }

    public function test_hot_only_не_открывает_cutting_gate(): void
    {
        $view = OrderKitchenView::open(10, 2, [
            new WorkUnitDraft(2, 'Суп', WorkUnitClass::Hot),
        ]);
        $id = $view->units()[0]->id();
        $view->assignBatch([$id], 2, StationCategory::Hot, 'bh');
        $view->markCooked($id, 2);

        $this->assertFalse($view->isCuttingGateOpen());
    }

    public function test_assign_класса_на_чужую_категорию_запрещён(): void
    {
        $view = $this->viewWithOrdinary(1);
        $id = $view->units()[0]->id();

        $this->expectException(\LogicException::class);
        $view->assignBatch([$id], 2, StationCategory::Hot, 'bh');
    }

    public function test_батч_больше_4_запрещён(): void
    {
        $drafts = [];
        for ($i = 1; $i <= 5; $i++) {
            $drafts[] = new WorkUnitDraft($i, "Р{$i}", WorkUnitClass::Ordinary);
        }
        $view = OrderKitchenView::open(10, 2, $drafts);
        $ids = array_map(static fn ($u) => $u->id(), $view->units());

        $this->expectException(\InvalidArgumentException::class);
        $view->assignBatch($ids, 1, StationCategory::Ordinary, 'b1');
    }

    public function test_resync_скелет_сбрасывает_и_рождает_заново(): void
    {
        $view = $this->viewWithOrdinary(1);
        $oldId = $view->units()[0]->id();
        $view->assignBatch([$oldId], 1, StationCategory::Ordinary, 'b1');
        $view->markCooked($oldId, 1);
        $this->assertTrue($view->isCuttingGateOpen());

        $view->resyncFromDrafts([
            new WorkUnitDraft(9, 'Новый', WorkUnitClass::Ordinary),
            new WorkUnitDraft(8, 'Суп', WorkUnitClass::Hot),
        ]);

        $active = array_values(array_filter(
            $view->units(),
            static fn ($u) => $u->isActive(),
        ));
        $this->assertCount(2, $active);
        $this->assertSame(WorkUnitStatus::Waiting, $active[0]->status());
        $this->assertFalse($view->isCuttingGateOpen());
        $this->assertSame(WorkUnitStatus::Cancelled, $view->unitById($oldId)->status());
    }

    /**
     * @return OrderKitchenView
     */
    private function viewWithOrdinary(int $count): OrderKitchenView
    {
        $drafts = [];
        for ($i = 1; $i <= $count; $i++) {
            $drafts[] = new WorkUnitDraft($i, "Ролл {$i}", WorkUnitClass::Ordinary);
        }

        return OrderKitchenView::open(10, 2, $drafts);
    }
}
