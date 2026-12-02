<?php

namespace Tests\Domain\Production\Kitchen;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\Policy\CookDispatchPolicy;
use App\Domain\Core\Production\ValueObject\CookStationSession;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CookDispatchPolicyTest extends TestCase
{
    public function test_пример1_fair_2_станции_8_единиц(): void
    {
        $view = $this->ordinaryOrder(10, 8, new DateTimeImmutable('2026-01-01 10:00:00'));
        $policy = new CookDispatchPolicy;
        $sessions = [
            new CookStationSession(1, StationCategory::Ordinary),
            new CookStationSession(2, StationCategory::Ordinary),
        ];

        $policy->dispatchClass(WorkUnitClass::Ordinary, [$view], $sessions);

        $byStation = $this->assignedByStation($view);
        $this->assertSame(4, $byStation[1] ?? 0);
        $this->assertSame(4, $byStation[2] ?? 0);
        $this->assertSame(0, $this->waitingCount($view));
    }

    public function test_пример2_chunk_12_затем_refill_fair_хвоста(): void
    {
        $view = $this->ordinaryOrder(10, 12, new DateTimeImmutable('2026-01-01 10:00:00'));
        $policy = new CookDispatchPolicy;
        $sessions = [
            new CookStationSession(1, StationCategory::Ordinary),
            new CookStationSession(2, StationCategory::Ordinary),
        ];

        $policy->dispatchClass(WorkUnitClass::Ordinary, [$view], $sessions);

        $this->assertSame(4, $this->assignedOn($view, 1));
        $this->assertSame(4, $this->assignedOn($view, 2));
        $this->assertSame(4, $this->waitingCount($view));

        foreach ($view->units() as $unit) {
            if ($unit->status() === WorkUnitStatus::Assigned) {
                $view->markCooked($unit->id(), (int) $unit->stationId());
            }
        }

        $policy->onStationBecameFree(WorkUnitClass::Ordinary, [$view], $sessions);

        $this->assertSame(0, $this->waitingCount($view));
        $this->assertSame(2, $this->assignedOn($view, 1));
        $this->assertSame(2, $this->assignedOn($view, 2));
    }

    public function test_пример3_fair_3_станции_12_единиц(): void
    {
        $view = $this->ordinaryOrder(10, 12, new DateTimeImmutable('2026-01-01 10:00:00'));
        $policy = new CookDispatchPolicy;
        $sessions = [
            new CookStationSession(1, StationCategory::Ordinary),
            new CookStationSession(2, StationCategory::Ordinary),
            new CookStationSession(3, StationCategory::Ordinary),
        ];

        $policy->dispatchClass(WorkUnitClass::Ordinary, [$view], $sessions);

        $this->assertSame(4, $this->assignedOn($view, 1));
        $this->assertSame(4, $this->assignedOn($view, 2));
        $this->assertSame(4, $this->assignedOn($view, 3));
        $this->assertSame(0, $this->waitingCount($view));
    }

    public function test_fair_almost_equal_10_на_3(): void
    {
        $view = $this->ordinaryOrder(10, 10, new DateTimeImmutable('2026-01-01 10:00:00'));
        $policy = new CookDispatchPolicy;
        $sessions = [
            new CookStationSession(1, StationCategory::Ordinary),
            new CookStationSession(2, StationCategory::Ordinary),
            new CookStationSession(3, StationCategory::Ordinary),
        ];

        $policy->dispatchClass(WorkUnitClass::Ordinary, [$view], $sessions);

        // rem=1 → меньшему номеру +1 к base=3 → 4,3,3
        $this->assertSame(4, $this->assignedOn($view, 1));
        $this->assertSame(3, $this->assignedOn($view, 2));
        $this->assertSame(3, $this->assignedOn($view, 3));
    }

    public function test_fifo_два_заказа_одна_станция(): void
    {
        $a = $this->ordinaryOrder(1, 4, new DateTimeImmutable('2026-01-01 10:00:00'));
        $b = $this->ordinaryOrder(2, 4, new DateTimeImmutable('2026-01-01 10:05:00'));
        $policy = new CookDispatchPolicy;
        $sessions = [new CookStationSession(1, StationCategory::Ordinary)];

        $policy->dispatchClass(WorkUnitClass::Ordinary, [$b, $a], $sessions);

        $this->assertSame(4, $this->assignedOn($a, 1));
        $this->assertSame(0, $this->assignedOn($b, 1));
        $this->assertSame(4, $this->waitingCount($b));
    }

    public function test_auto_return_mid_batch_и_redispatch(): void
    {
        $view = $this->ordinaryOrder(10, 4, new DateTimeImmutable('2026-01-01 10:00:00'));
        $policy = new CookDispatchPolicy;
        $sessions = [new CookStationSession(1, StationCategory::Ordinary)];

        $policy->dispatchClass(WorkUnitClass::Ordinary, [$view], $sessions);
        $this->assertSame(4, $this->assignedOn($view, 1));

        $first = null;
        foreach ($view->units() as $unit) {
            if ($unit->status() === WorkUnitStatus::Assigned) {
                $first = $unit;
                break;
            }
        }
        $this->assertNotNull($first);
        $view->markCooked($first->id(), 1);

        $policy->onStationLeft(WorkUnitClass::Ordinary, [$view], $sessions, 1);

        $this->assertSame(WorkUnitStatus::Cooked, $view->unitById($first->id())->status());
        // 3 вернулись в Waiting и сразу снова назначены на единственную свободную станцию
        $this->assertSame(3, $this->assignedOn($view, 1));
        $this->assertSame(0, $this->waitingCount($view));
    }

    public function test_d_n_частично_занятая_идёт_в_chunk(): void
    {
        $view = $this->ordinaryOrder(10, 6, new DateTimeImmutable('2026-01-01 10:00:00'));
        $policy = new CookDispatchPolicy;
        $sessions = [
            new CookStationSession(1, StationCategory::Ordinary),
            new CookStationSession(2, StationCategory::Ordinary),
        ];

        // Заняли станцию 1 вручную 1 единицей → не все N свободны → chunk refill
        $manual = $view->units()[0]->id();
        $view->assignBatch([$manual], 1, StationCategory::Ordinary, 'manual');

        $policy->dispatchClass(WorkUnitClass::Ordinary, [$view], $sessions);

        $this->assertSame(1, $this->assignedOn($view, 1));
        $this->assertSame(4, $this->assignedOn($view, 2));
        $this->assertSame(1, $this->waitingCount($view));
    }

    private function ordinaryOrder(int $orderId, int $count, DateTimeImmutable $openedAt): OrderKitchenView
    {
        $drafts = [];
        for ($i = 1; $i <= $count; $i++) {
            $drafts[] = new WorkUnitDraft($i, "Ролл {$i}", WorkUnitClass::Ordinary);
        }

        return OrderKitchenView::open($orderId, 2, $drafts, $openedAt);
    }

    private function waitingCount(OrderKitchenView $view): int
    {
        $n = 0;
        foreach ($view->units() as $unit) {
            if ($unit->status() === WorkUnitStatus::Waiting) {
                $n++;
            }
        }

        return $n;
    }

    private function assignedOn(OrderKitchenView $view, int $stationId): int
    {
        return $view->assignedCountOnStation($stationId);
    }

    /**
     * @return array<int, int>
     */
    private function assignedByStation(OrderKitchenView $view): array
    {
        $map = [];
        foreach ($view->units() as $unit) {
            if ($unit->status() === WorkUnitStatus::Assigned && $unit->stationId() !== null) {
                $sid = $unit->stationId();
                $map[$sid] = ($map[$sid] ?? 0) + 1;
            }
        }

        return $map;
    }
}
