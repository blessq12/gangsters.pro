<?php

namespace App\Domain\Core\Production\Policy;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Entity\WorkUnit;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\ValueObject\CookStationSession;

/**
 * Автораздача готовки Ordinary/Hot по спеку 03.
 *
 * DEFAULT (не закрытый OD-lock):
 * - D-FREE: станция свободна ⇔ 0 Assigned на ней по всем заказам пула
 * - D-N: FAIR_SPLIT только если V ≤ N×CAP и все N сессий class свободны; иначе CHUNK_QUEUE_REFILL
 *
 * Без CUTTER_REFILL (шаг 07).
 */
final class CookDispatchPolicy
{
    public const int CAP = 4;

    private int $batchSeq = 1;

    /**
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CookStationSession>  $activeSessions
     */
    public function dispatchClass(
        WorkUnitClass $class,
        array $orders,
        array $activeSessions,
    ): void {
        $category = $this->categoryFor($class);
        $sessions = $this->sessionsForCategory($activeSessions, $category);
        $N = count($sessions);
        if ($N === 0) {
            return;
        }

        $orders = $this->activeOrders($orders);
        $waiting = $this->waitingFifo($orders, $class);
        $V = count($waiting);
        if ($V === 0) {
            return;
        }

        $free = $this->freeSessions($sessions, $orders);
        if ($free === []) {
            return;
        }

        $allFree = count($free) === $N;
        // D-N: полный fair только когда все сессии свободны и объём ≤ N×CAP
        if ($V <= $N * self::CAP && $allFree) {
            $this->fairSplit($orders, $free, $waiting, $category);

            return;
        }

        $this->chunkQueueRefill($orders, $free, $waiting, $category);
    }

    /**
     * Уход со станции: автовозврат Assigned→Waiting по всем заказам + повторный dispatch.
     *
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CookStationSession>  $activeSessions
     */
    public function onStationLeft(
        WorkUnitClass $class,
        array $orders,
        array $activeSessions,
        int $stationId,
    ): void {
        foreach ($this->activeOrders($orders) as $order) {
            $order->returnAssignedFromStation($stationId);
        }

        $this->dispatchClass($class, $orders, $activeSessions);
    }

    /**
     * Станция стала свободна (например все Assigned довели до Cooked) → refill.
     *
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CookStationSession>  $activeSessions
     */
    public function onStationBecameFree(
        WorkUnitClass $class,
        array $orders,
        array $activeSessions,
    ): void {
        $this->dispatchClass($class, $orders, $activeSessions);
    }

    /**
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CookStationSession>  $free
     * @param  list<array{order: OrderKitchenView, unit: WorkUnit}>  $waiting
     */
    private function fairSplit(
        array $orders,
        array $free,
        array $waiting,
        StationCategory $category,
    ): void {
        $N = count($free);
        $V = count($waiting);
        if ($N === 0 || $V === 0) {
            return;
        }

        if ($V > $N * self::CAP) {
            throw new \LogicException('FAIR_SPLIT вызван при V > N×CAP — нужен CHUNK_QUEUE.');
        }

        usort(
            $free,
            static fn (CookStationSession $a, CookStationSession $b): int => $a->stationId <=> $b->stationId,
        );

        $base = intdiv($V, $N);
        $rem = $V % $N;
        $i = 0;

        foreach ($free as $index => $session) {
            $size = $base + ($index < $rem ? 1 : 0);
            if ($size < 1) {
                continue;
            }

            $chunk = array_slice($waiting, $i, $size);
            $i += $size;
            $this->assignChunk($chunk, $session->stationId, $category);
        }
    }

    /**
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CookStationSession>  $free
     * @param  list<array{order: OrderKitchenView, unit: WorkUnit}>  $waiting
     */
    private function chunkQueueRefill(
        array $orders,
        array $free,
        array $waiting,
        StationCategory $category,
    ): void {
        usort(
            $free,
            static fn (CookStationSession $a, CookStationSession $b): int => $a->stationId <=> $b->stationId,
        );

        $queue = $waiting;
        foreach ($free as $session) {
            if ($queue === []) {
                return;
            }

            $take = min(self::CAP, count($queue));
            $chunk = array_slice($queue, 0, $take);
            $queue = array_slice($queue, $take);
            $this->assignChunk($chunk, $session->stationId, $category);
        }
    }

    /**
     * @param  list<array{order: OrderKitchenView, unit: WorkUnit}>  $chunk
     */
    private function assignChunk(array $chunk, int $stationId, StationCategory $category): void
    {
        /** @var array<int, list<string>> $byOrder */
        $byOrder = [];
        /** @var array<int, OrderKitchenView> $orderMap */
        $orderMap = [];

        foreach ($chunk as $row) {
            $orderId = $row['order']->orderId();
            $byOrder[$orderId][] = $row['unit']->id();
            $orderMap[$orderId] = $row['order'];
        }

        foreach ($byOrder as $orderId => $unitIds) {
            $batchId = 'batch-'.$stationId.'-'.$this->batchSeq;
            $this->batchSeq++;
            $orderMap[$orderId]->assignBatch($unitIds, $stationId, $category, $batchId);
        }
    }

    /**
     * @param  list<OrderKitchenView>  $orders
     * @return list<OrderKitchenView>
     */
    private function activeOrders(array $orders): array
    {
        $out = [];
        foreach ($orders as $order) {
            if (! $order instanceof OrderKitchenView) {
                throw new \InvalidArgumentException('Ожидался OrderKitchenView.');
            }
            if (! $order->isCancelled()) {
                $out[] = $order;
            }
        }

        return $out;
    }

    /**
     * @param  list<CookStationSession>  $sessions
     * @return list<CookStationSession>
     */
    private function sessionsForCategory(array $sessions, StationCategory $category): array
    {
        $out = [];
        foreach ($sessions as $session) {
            if (! $session instanceof CookStationSession) {
                throw new \InvalidArgumentException('Ожидался CookStationSession.');
            }
            if ($session->category === $category) {
                $out[] = $session;
            }
        }

        return $out;
    }

    /**
     * D-FREE: свободна ⇔ 0 Assigned на станции во всём пуле заказов.
     *
     * @param  list<CookStationSession>  $sessions
     * @param  list<OrderKitchenView>  $orders
     * @return list<CookStationSession>
     */
    private function freeSessions(array $sessions, array $orders): array
    {
        $free = [];
        foreach ($sessions as $session) {
            $assigned = 0;
            foreach ($orders as $order) {
                $assigned += $order->assignedCountOnStation($session->stationId);
            }
            if ($assigned === 0) {
                $free[] = $session;
            }
        }

        return $free;
    }

    /**
     * FIFO: openedAt ↑, затем id единицы (порядок рождения).
     *
     * @param  list<OrderKitchenView>  $orders
     * @return list<array{order: OrderKitchenView, unit: WorkUnit}>
     */
    private function waitingFifo(array $orders, WorkUnitClass $class): array
    {
        $rows = [];
        foreach ($orders as $order) {
            foreach ($order->units() as $unit) {
                if (
                    $unit->isActive()
                    && $unit->status() === WorkUnitStatus::Waiting
                    && $unit->class() === $class
                ) {
                    $rows[] = ['order' => $order, 'unit' => $unit];
                }
            }
        }

        usort(
            $rows,
            static function (array $a, array $b): int {
                $cmp = $a['order']->openedAt() <=> $b['order']->openedAt();
                if ($cmp !== 0) {
                    return $cmp;
                }

                return $a['unit']->id() <=> $b['unit']->id();
            },
        );

        return $rows;
    }

    private function categoryFor(WorkUnitClass $class): StationCategory
    {
        return match ($class) {
            WorkUnitClass::Ordinary => StationCategory::Ordinary,
            WorkUnitClass::Hot => StationCategory::Hot,
        };
    }
}
