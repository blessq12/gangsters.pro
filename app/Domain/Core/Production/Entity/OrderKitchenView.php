<?php

namespace App\Domain\Core\Production\Entity;

use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\Event\AssemblyGateOpened;
use App\Domain\Core\Production\Event\BatchAssigned;
use App\Domain\Core\Production\Event\CuttingGateOpened;
use App\Domain\Core\Production\Event\KitchenOrderCancelled;
use App\Domain\Core\Production\Event\KitchenOrderOpened;
use App\Domain\Core\Production\Event\KitchenOrderResynced;
use App\Domain\Core\Production\Event\StationLeftUnitsReturned;
use App\Domain\Core\Production\Event\WorkUnitCooked;
use App\Domain\Core\Production\Event\WorkUnitCuttingStarted;
use App\Domain\Core\Production\Event\WorkUnitPacked;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use DateTimeImmutable;

/**
 * Агрегат «заказ на кухне» (working name из 02; канон имени — OD-AGG).
 * To-be контур станций/единиц; не смешивать со старым KitchenTicket (свободный пул).
 */
final class OrderKitchenView
{
    /** @var list<object> */
    private array $domainEvents = [];

    /**
     * @param  list<WorkUnit>  $units
     */
    private function __construct(
        private readonly int $orderId,
        private readonly int $branchId,
        private readonly DateTimeImmutable $openedAt,
        private array $units,
        private bool $cuttingGateOpen,
        private bool $assemblyGateOpen,
        private bool $cancelled,
        private int $nextUnitSeq,
    ) {}

    /**
     * @param  list<WorkUnitDraft>  $drafts
     */
    public static function open(
        int $orderId,
        int $branchId,
        array $drafts,
        ?DateTimeImmutable $openedAt = null,
    ): self {
        if ($orderId < 1) {
            throw new \InvalidArgumentException('orderId должен быть положительным.');
        }

        if ($branchId < 1) {
            throw new \InvalidArgumentException('branchId должен быть положительным.');
        }

        if ($drafts === []) {
            throw new \InvalidArgumentException('Нельзя открыть кухню без единиц.');
        }

        $view = new self(
            orderId: $orderId,
            branchId: $branchId,
            openedAt: $openedAt ?? new DateTimeImmutable,
            units: [],
            cuttingGateOpen: false,
            assemblyGateOpen: false,
            cancelled: false,
            nextUnitSeq: 1,
        );

        foreach ($drafts as $draft) {
            if (! $draft instanceof WorkUnitDraft) {
                throw new \InvalidArgumentException('Ожидался WorkUnitDraft.');
            }
            $view->units[] = $view->birthUnit($draft);
        }

        $view->record(new KitchenOrderOpened(
            orderId: $orderId,
            branchId: $branchId,
            unitCount: count($view->units),
        ));

        return $view;
    }

    /**
     * Восстановление из persistence (без доменных событий).
     *
     * @param  list<WorkUnit>  $units
     */
    public static function restore(
        int $orderId,
        int $branchId,
        DateTimeImmutable $openedAt,
        array $units,
        bool $cuttingGateOpen,
        bool $assemblyGateOpen,
        bool $cancelled,
        int $nextUnitSeq,
    ): self {
        if ($orderId < 1 || $branchId < 1) {
            throw new \InvalidArgumentException('orderId/branchId должны быть положительными.');
        }

        if ($nextUnitSeq < 1) {
            throw new \InvalidArgumentException('nextUnitSeq должен быть ≥ 1.');
        }

        foreach ($units as $unit) {
            if (! $unit instanceof WorkUnit) {
                throw new \InvalidArgumentException('Ожидался WorkUnit.');
            }
        }

        return new self(
            orderId: $orderId,
            branchId: $branchId,
            openedAt: $openedAt,
            units: array_values($units),
            cuttingGateOpen: $cuttingGateOpen,
            assemblyGateOpen: $assemblyGateOpen,
            cancelled: $cancelled,
            nextUnitSeq: $nextUnitSeq,
        );
    }

    public function nextUnitSeq(): int
    {
        return $this->nextUnitSeq;
    }

    public function orderId(): int
    {
        return $this->orderId;
    }

    public function branchId(): int
    {
        return $this->branchId;
    }

    public function openedAt(): DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled;
    }

    /** Число Assigned на станции (для D-FREE в политике раздачи готовки). */
    public function assignedCountOnStation(int $stationId): int
    {
        $n = 0;
        foreach ($this->units as $unit) {
            if (
                $unit->status() === WorkUnitStatus::Assigned
                && $unit->stationId() === $stationId
            ) {
                $n++;
            }
        }

        return $n;
    }

    /** Число Cutting на станции нарезки (DEFAULT D-FREE для Cutter). */
    public function cuttingCountOnStation(int $stationId): int
    {
        $n = 0;
        foreach ($this->units as $unit) {
            if (
                $unit->status() === WorkUnitStatus::Cutting
                && $unit->stationId() === $stationId
            ) {
                $n++;
            }
        }

        return $n;
    }

    public function isCuttingGateOpen(): bool
    {
        return $this->cuttingGateOpen;
    }

    public function isAssemblyGateOpen(): bool
    {
        return $this->assemblyGateOpen;
    }

    /**
     * @return list<WorkUnit>
     */
    public function units(): array
    {
        return $this->units;
    }

    public function unitById(string $unitId): WorkUnit
    {
        foreach ($this->units as $unit) {
            if ($unit->id() === $unitId) {
                return $unit;
            }
        }

        throw new \InvalidArgumentException('Единица не найдена.');
    }

    /**
     * Примитивное назначение батча (без FAIR/CHUNK — шаг 06).
     *
     * @param  list<string>  $unitIds
     */
    public function assignBatch(
        array $unitIds,
        int $stationId,
        StationCategory $stationCategory,
        string $batchId,
    ): void {
        $this->assertNotCancelled();

        if ($unitIds === []) {
            throw new \InvalidArgumentException('Батч не может быть пустым.');
        }

        if (count($unitIds) > 4) {
            throw new \InvalidArgumentException('Батч готовки не больше 4 единиц.');
        }

        if ($stationCategory === StationCategory::Cutter) {
            throw new \LogicException('Готовку нельзя назначить на станцию Нарезчик.');
        }

        $expectedClass = $stationCategory === StationCategory::Ordinary
            ? WorkUnitClass::Ordinary
            : WorkUnitClass::Hot;

        foreach ($unitIds as $unitId) {
            $unit = $this->unitById($unitId);
            if ($unit->class() !== $expectedClass) {
                throw new \LogicException('Класс единицы не совпадает с категорией станции.');
            }
            $unit->assign($stationId, $batchId);
        }

        $this->record(new BatchAssigned(
            orderId: $this->orderId,
            stationId: $stationId,
            batchId: $batchId,
            unitIds: array_values($unitIds),
        ));
    }

    public function markCooked(string $unitId, int $stationId): void
    {
        $this->assertNotCancelled();
        $unit = $this->unitById($unitId);
        $unit->markCooked($stationId);

        $this->record(new WorkUnitCooked(
            orderId: $this->orderId,
            unitId: $unitId,
            productId: $unit->productId(),
        ));

        $this->recomputeCuttingGate();
    }

    public function returnAssignedFromStation(int $stationId): void
    {
        $this->assertNotCancelled();

        $returned = [];
        foreach ($this->units as $unit) {
            if (
                $unit->status() === WorkUnitStatus::Assigned
                && $unit->stationId() === $stationId
            ) {
                $unit->returnToWaiting();
                $returned[] = $unit->id();
            }
        }

        if ($returned === []) {
            return;
        }

        $this->record(new StationLeftUnitsReturned(
            orderId: $this->orderId,
            stationId: $stationId,
            unitIds: $returned,
        ));
    }

    public function startCutting(string $unitId, int $cutterStationId): void
    {
        $this->assertNotCancelled();

        if (! $this->cuttingGateOpen) {
            throw new \LogicException('CuttingGate закрыт — нарезка запрещена.');
        }

        $unit = $this->unitById($unitId);
        $unit->startCutting($cutterStationId);

        $this->record(new WorkUnitCuttingStarted(
            orderId: $this->orderId,
            unitId: $unitId,
            cutterStationId: $cutterStationId,
        ));
    }

    public function markPacked(string $unitId, int $cutterStationId): void
    {
        $this->assertNotCancelled();
        $unit = $this->unitById($unitId);
        $unit->markPacked($cutterStationId);

        $this->record(new WorkUnitPacked(
            orderId: $this->orderId,
            unitId: $unitId,
        ));

        $this->recomputeAssemblyGate();
    }

    /** DEFAULT D-CUT-RETURN (не lock OD-CUT-RETURN). */
    public function returnCuttingFromCutterStation(int $cutterStationId): void
    {
        $this->assertNotCancelled();

        foreach ($this->units as $unit) {
            if (
                $unit->status() === WorkUnitStatus::Cutting
                && $unit->stationId() === $cutterStationId
            ) {
                $unit->returnFromCuttingToCooked();
            }
        }
    }

    public function cancel(): void
    {
        if ($this->cancelled) {
            return;
        }

        foreach ($this->units as $unit) {
            if ($unit->status() === WorkUnitStatus::Packed) {
                continue;
            }
            if ($unit->status() !== WorkUnitStatus::Cancelled) {
                $unit->cancel();
            }
        }

        $this->cancelled = true;
        $this->cuttingGateOpen = false;
        $this->assemblyGateOpen = false;
        $this->record(new KitchenOrderCancelled(orderId: $this->orderId));
    }

    /**
     * Скелет resync: все старые единицы cancelForResync, новые из drafts, гейты с нуля.
     *
     * @param  list<WorkUnitDraft>  $drafts
     */
    public function resyncFromDrafts(array $drafts): void
    {
        if ($this->cancelled) {
            throw new \LogicException('Нельзя пересобирать отменённую кухню заказа.');
        }

        if ($drafts === []) {
            throw new \InvalidArgumentException('Resync требует хотя бы одну единицу.');
        }

        foreach ($this->units as $unit) {
            $unit->cancelForResync();
        }

        foreach ($drafts as $draft) {
            if (! $draft instanceof WorkUnitDraft) {
                throw new \InvalidArgumentException('Ожидался WorkUnitDraft.');
            }
            $this->units[] = $this->birthUnit($draft);
        }

        $this->cuttingGateOpen = false;
        $this->assemblyGateOpen = false;
        $this->recomputeCuttingGate();
        $this->recomputeAssemblyGate();

        $active = count(array_filter(
            $this->units,
            static fn (WorkUnit $u): bool => $u->isActive(),
        ));

        $this->record(new KitchenOrderResynced(
            orderId: $this->orderId,
            unitCount: $active,
        ));
    }

    public function recomputeCuttingGate(): void
    {
        if ($this->cancelled) {
            $this->cuttingGateOpen = false;

            return;
        }

        $ordinary = array_values(array_filter(
            $this->units,
            static fn (WorkUnit $u): bool => $u->isActive() && $u->class() === WorkUnitClass::Ordinary,
        ));

        // OD-GATE-HOT-ONLY: без Ordinary гейт не открываем молча.
        if ($ordinary === []) {
            $this->cuttingGateOpen = false;

            return;
        }

        foreach ($ordinary as $unit) {
            if (! $unit->isAtLeastCookedOnSuccessPath()) {
                $this->cuttingGateOpen = false;

                return;
            }
        }

        if (! $this->cuttingGateOpen) {
            $this->cuttingGateOpen = true;
            $this->record(new CuttingGateOpened(orderId: $this->orderId));
        }
    }

    public function recomputeAssemblyGate(): void
    {
        if ($this->cancelled) {
            $this->assemblyGateOpen = false;

            return;
        }

        $active = array_values(array_filter(
            $this->units,
            static fn (WorkUnit $u): bool => $u->isActive(),
        ));

        if ($active === []) {
            $this->assemblyGateOpen = false;

            return;
        }

        foreach ($active as $unit) {
            if ($unit->status() !== WorkUnitStatus::Packed) {
                $this->assemblyGateOpen = false;

                return;
            }
        }

        if (! $this->assemblyGateOpen) {
            $this->assemblyGateOpen = true;
            $this->record(new AssemblyGateOpened(orderId: $this->orderId));
        }
    }

    /**
     * @return list<object>
     */
    public function pullDomainEvents(): array
    {
        $events = $this->domainEvents;
        $this->domainEvents = [];

        return $events;
    }

    private function birthUnit(WorkUnitDraft $draft): WorkUnit
    {
        $id = 'u-'.$this->orderId.'-'.$this->nextUnitSeq;
        $this->nextUnitSeq++;

        return WorkUnit::birth(
            id: $id,
            productId: $draft->productId,
            name: $draft->name,
            class: $draft->class,
        );
    }

    private function assertNotCancelled(): void
    {
        if ($this->cancelled) {
            throw new \LogicException('Кухня заказа отменена.');
        }
    }

    private function record(object $event): void
    {
        $this->domainEvents[] = $event;
    }
}
