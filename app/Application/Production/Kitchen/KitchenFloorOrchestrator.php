<?php

namespace App\Application\Production\Kitchen;

use App\Application\Shared\DomainEventPublisher;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Policy\CookDispatchPolicy;
use App\Domain\Core\Production\Policy\CutterDispatchPolicy;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Domain\Core\Production\Repository\StationShiftRepository;

/**
 * Оркестрация cook/cutter policies по филиалу. Правила — в Domain Policy.
 */
final class KitchenFloorOrchestrator
{
    public function __construct(
        private readonly OrderKitchenViewRepository $kitchens,
        private readonly StationShiftRepository $shifts,
        private readonly CookDispatchPolicy $cookDispatch,
        private readonly CutterDispatchPolicy $cutterDispatch,
        private readonly DomainEventPublisher $events,
    ) {}

    public function redispatchCook(int $branchId, WorkUnitClass $class): void
    {
        $orders = $this->kitchens->listActiveByBranch($branchId);
        $category = $class === WorkUnitClass::Ordinary
            ? StationCategory::Ordinary
            : StationCategory::Hot;
        $sessions = $this->shifts->activeCookSessions($branchId, $category);
        $this->cookDispatch->dispatchClass($class, $orders, $sessions);
        $this->persistAndPublish($orders);
    }

    public function redispatchAllCook(int $branchId): void
    {
        $this->redispatchCook($branchId, WorkUnitClass::Ordinary);
        $this->redispatchCook($branchId, WorkUnitClass::Hot);
    }

    public function refillCutter(int $branchId): void
    {
        $orders = $this->kitchens->listActiveByBranch($branchId);
        $cutters = $this->shifts->activeCutterSessions($branchId);
        $this->cutterDispatch->refill($orders, $cutters);
        $this->persistAndPublish($orders);
    }

    public function onCookStationLeft(int $branchId, WorkUnitClass $class, int $stationId): void
    {
        $orders = $this->kitchens->listActiveByBranch($branchId);
        $category = $class === WorkUnitClass::Ordinary
            ? StationCategory::Ordinary
            : StationCategory::Hot;
        $sessions = $this->shifts->activeCookSessions($branchId, $category);
        $this->cookDispatch->onStationLeft($class, $orders, $sessions, $stationId);
        $this->persistAndPublish($orders);
        $this->refillCutter($branchId);
    }

    public function onCutterStationLeft(int $branchId, int $stationId): void
    {
        $orders = $this->kitchens->listActiveByBranch($branchId);
        $cutters = $this->shifts->activeCutterSessions($branchId);
        $this->cutterDispatch->onCutterLeft($orders, $cutters, $stationId);
        $this->persistAndPublish($orders);
    }

    public function onAfterCookProgress(int $branchId, WorkUnitClass $class): void
    {
        $orders = $this->kitchens->listActiveByBranch($branchId);
        $category = $class === WorkUnitClass::Ordinary
            ? StationCategory::Ordinary
            : StationCategory::Hot;
        $sessions = $this->shifts->activeCookSessions($branchId, $category);
        $this->cookDispatch->onStationBecameFree($class, $orders, $sessions);
        $this->persistAndPublish($orders);

        $orders = $this->kitchens->listActiveByBranch($branchId);
        $cutters = $this->shifts->activeCutterSessions($branchId);
        $this->cutterDispatch->onAfterCookProgress($orders, $cutters);
        $this->persistAndPublish($orders);
    }

    /**
     * @param  list<\App\Domain\Core\Production\Entity\OrderKitchenView>  $orders
     */
    private function persistAndPublish(array $orders): void
    {
        foreach ($orders as $order) {
            $this->kitchens->save($order);
            $this->events->publish($order);
        }
    }
}
