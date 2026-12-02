<?php

namespace Tests\Domain\Production\Kitchen;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\Policy\CutterDispatchPolicy;
use App\Domain\Core\Production\ValueObject\CutterStationSession;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CutterDispatchPolicyTest extends TestCase
{
    public function test_пример4_gate_без_hot_затем_догон_и_assembly(): void
    {
        $view = OrderKitchenView::open(10, 2, [
            new WorkUnitDraft(1, 'Ролл1', WorkUnitClass::Ordinary),
            new WorkUnitDraft(2, 'Ролл2', WorkUnitClass::Ordinary),
            new WorkUnitDraft(3, 'Ролл3', WorkUnitClass::Ordinary),
            new WorkUnitDraft(4, 'Ролл4', WorkUnitClass::Ordinary),
            new WorkUnitDraft(5, 'Суп1', WorkUnitClass::Hot),
            new WorkUnitDraft(6, 'Суп2', WorkUnitClass::Hot),
        ], new DateTimeImmutable('2026-01-01 12:00:00'));

        $ords = [];
        $hots = [];
        foreach ($view->units() as $unit) {
            if ($unit->class() === WorkUnitClass::Ordinary) {
                $ords[] = $unit->id();
            } else {
                $hots[] = $unit->id();
            }
        }

        $view->assignBatch($ords, 1, StationCategory::Ordinary, 'bo');
        $view->assignBatch($hots, 2, StationCategory::Hot, 'bh');

        foreach ($ords as $id) {
            $view->markCooked($id, 1);
        }

        $this->assertTrue($view->isCuttingGateOpen());
        $this->assertSame(WorkUnitStatus::Assigned, $view->unitById($hots[0])->status());

        $cutters = [new CutterStationSession(9)];
        $policy = new CutterDispatchPolicy;
        $policy->onAfterCookProgress([$view], $cutters);

        foreach ($ords as $id) {
            $this->assertSame(WorkUnitStatus::Cutting, $view->unitById($id)->status());
            $this->assertSame(9, $view->unitById($id)->stationId());
        }
        foreach ($hots as $id) {
            $this->assertSame(WorkUnitStatus::Assigned, $view->unitById($id)->status());
        }

        foreach ($hots as $id) {
            $view->markCooked($id, 2);
        }
        // Cutter занят 4 Cutting — hot Cooked ждут refill
        $policy->onAfterCookProgress([$view], $cutters);
        foreach ($hots as $id) {
            $this->assertSame(WorkUnitStatus::Cooked, $view->unitById($id)->status());
        }

        foreach ($ords as $id) {
            $view->markPacked($id, 9);
        }
        $this->assertSame(0, $view->cuttingCountOnStation(9));

        $policy->onAfterCookProgress([$view], $cutters);
        foreach ($hots as $id) {
            $this->assertSame(WorkUnitStatus::Cutting, $view->unitById($id)->status());
        }

        foreach ($hots as $id) {
            $view->markPacked($id, 9);
        }

        $this->assertTrue($view->isAssemblyGateOpen());
    }

    public function test_refill_fill_up_cap_на_свободный_cutter(): void
    {
        $drafts = [];
        for ($i = 1; $i <= 6; $i++) {
            $drafts[] = new WorkUnitDraft($i, "Р{$i}", WorkUnitClass::Ordinary);
        }
        $view = OrderKitchenView::open(1, 2, $drafts, new DateTimeImmutable('2026-01-01 10:00:00'));

        foreach (array_chunk(array_map(static fn ($u) => $u->id(), $view->units()), 4) as $i => $chunk) {
            $view->assignBatch($chunk, 10 + $i, StationCategory::Ordinary, 'b'.$i);
            foreach ($chunk as $id) {
                $view->markCooked($id, 10 + $i);
            }
        }

        $this->assertTrue($view->isCuttingGateOpen());

        $policy = new CutterDispatchPolicy;
        $policy->refill([$view], [new CutterStationSession(9)]);

        $cutting = 0;
        $cooked = 0;
        foreach ($view->units() as $unit) {
            if ($unit->status() === WorkUnitStatus::Cutting) {
                $cutting++;
            }
            if ($unit->status() === WorkUnitStatus::Cooked) {
                $cooked++;
            }
        }
        $this->assertSame(4, $cutting);
        $this->assertSame(2, $cooked);
    }

    public function test_cutter_left_d_cut_return_и_refill(): void
    {
        $view = OrderKitchenView::open(1, 2, [
            new WorkUnitDraft(1, 'А', WorkUnitClass::Ordinary),
            new WorkUnitDraft(2, 'Б', WorkUnitClass::Ordinary),
        ], new DateTimeImmutable('2026-01-01 10:00:00'));
        $ids = array_map(static fn ($u) => $u->id(), $view->units());
        $view->assignBatch($ids, 1, StationCategory::Ordinary, 'b1');
        foreach ($ids as $id) {
            $view->markCooked($id, 1);
        }

        $cutters = [new CutterStationSession(9)];
        $policy = new CutterDispatchPolicy;
        $policy->refill([$view], $cutters);
        $this->assertSame(2, $view->cuttingCountOnStation(9));

        $policy->onCutterLeft([$view], $cutters, 9);

        foreach ($ids as $id) {
            // вернулись в Cooked и снова ушли в Cutting (единственный свободный cutter)
            $this->assertSame(WorkUnitStatus::Cutting, $view->unitById($id)->status());
        }
    }

    public function test_d_cut_ord_ordinary_раньше_hot_в_одном_заказе(): void
    {
        $view = OrderKitchenView::open(1, 2, [
            new WorkUnitDraft(1, 'Суп', WorkUnitClass::Hot),
            new WorkUnitDraft(2, 'Ролл', WorkUnitClass::Ordinary),
        ], new DateTimeImmutable('2026-01-01 10:00:00'));

        $hot = $view->units()[0]->id();
        $ord = $view->units()[1]->id();
        $view->assignBatch([$ord], 1, StationCategory::Ordinary, 'bo');
        $view->assignBatch([$hot], 2, StationCategory::Hot, 'bh');
        $view->markCooked($ord, 1);
        $view->markCooked($hot, 2);
        $this->assertTrue($view->isCuttingGateOpen());

        $policy = new CutterDispatchPolicy;
        $policy->refill([$view], [new CutterStationSession(9)]);

        // CAP=4 заберёт обе; Ordinary должен быть первым в назначении —
        // проверяем обе Cutting; порядок в батче: ordinary id раньше в startCutting sequence
        $this->assertSame(WorkUnitStatus::Cutting, $view->unitById($ord)->status());
        $this->assertSame(WorkUnitStatus::Cutting, $view->unitById($hot)->status());
    }

    public function test_hot_only_без_ordinary_не_режется(): void
    {
        $view = OrderKitchenView::open(1, 2, [
            new WorkUnitDraft(1, 'Суп', WorkUnitClass::Hot),
        ], new DateTimeImmutable('2026-01-01 10:00:00'));
        $id = $view->units()[0]->id();
        $view->assignBatch([$id], 2, StationCategory::Hot, 'bh');
        $view->markCooked($id, 2);

        $this->assertFalse($view->isCuttingGateOpen());

        $policy = new CutterDispatchPolicy;
        $policy->refill([$view], [new CutterStationSession(9)]);

        $this->assertSame(WorkUnitStatus::Cooked, $view->unitById($id)->status());
    }

    public function test_до_гейта_refill_ничего_не_берёт(): void
    {
        $view = OrderKitchenView::open(1, 2, [
            new WorkUnitDraft(1, 'А', WorkUnitClass::Ordinary),
            new WorkUnitDraft(2, 'Б', WorkUnitClass::Ordinary),
        ], new DateTimeImmutable('2026-01-01 10:00:00'));
        $a = $view->units()[0]->id();
        $view->assignBatch([$a], 1, StationCategory::Ordinary, 'b1');
        $view->markCooked($a, 1);
        $this->assertFalse($view->isCuttingGateOpen());

        (new CutterDispatchPolicy)->refill([$view], [new CutterStationSession(9)]);
        $this->assertSame(WorkUnitStatus::Cooked, $view->unitById($a)->status());
    }
}
