<?php

namespace App\Domain\Core\Production\Policy;

use App\Domain\Core\Production\Entity\OrderKitchenView;
use App\Domain\Core\Production\Entity\WorkUnit;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;
use App\Domain\Core\Production\ValueObject\CutterStationSession;

/**
 * Пул нарезки по спеку 03 §8.
 *
 * DEFAULT (не закрытый OD-lock):
 * - D-CUT-BATCH: fill-up до CAP=4 на свободный Cutter
 * - D-CUT-RETURN: Cutting→Cooked при уходе + refill
 * - D-CUT-ORD: при равном FIFO заказа Ordinary раньше Hot
 * - D-FREE для Cutter: свободен ⇔ 0 Cutting на станции
 *
 * OD-GATE-HOT-ONLY: не открываем гейт здесь — агрегат уже не открывает без Ordinary.
 */
final class CutterDispatchPolicy
{
    public const int CAP = 4;

    /**
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CutterStationSession>  $cutterSessions
     */
    public function refill(array $orders, array $cutterSessions): void
    {
        $orders = $this->activeOrders($orders);
        $candidates = $this->cookedCandidatesFifo($orders);
        if ($candidates === []) {
            return;
        }

        $free = $this->freeCutters($cutterSessions, $orders);
        if ($free === []) {
            return;
        }

        usort(
            $free,
            static fn (CutterStationSession $a, CutterStationSession $b): int => $a->stationId <=> $b->stationId,
        );

        foreach ($free as $session) {
            if ($candidates === []) {
                return;
            }

            $take = min(self::CAP, count($candidates));
            $chunk = array_slice($candidates, 0, $take);
            $candidates = array_slice($candidates, $take);

            foreach ($chunk as $row) {
                $row['order']->startCutting($row['unit']->id(), $session->stationId);
            }
        }
    }

    /**
     * После Cooked / открытия гейта — тот же refill (гейты уже в агрегате).
     *
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CutterStationSession>  $cutterSessions
     */
    public function onAfterCookProgress(array $orders, array $cutterSessions): void
    {
        $this->refill($orders, $cutterSessions);
    }

    /**
     * DEFAULT D-CUT-RETURN.
     *
     * @param  list<OrderKitchenView>  $orders
     * @param  list<CutterStationSession>  $cutterSessions
     */
    public function onCutterLeft(
        array $orders,
        array $cutterSessions,
        int $cutterStationId,
    ): void {
        foreach ($this->activeOrders($orders) as $order) {
            $order->returnCuttingFromCutterStation($cutterStationId);
        }

        $this->refill($orders, $cutterSessions);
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
     * @param  list<CutterStationSession>  $sessions
     * @param  list<OrderKitchenView>  $orders
     * @return list<CutterStationSession>
     */
    private function freeCutters(array $sessions, array $orders): array
    {
        $free = [];
        foreach ($sessions as $session) {
            if (! $session instanceof CutterStationSession) {
                throw new \InvalidArgumentException('Ожидался CutterStationSession.');
            }

            $cutting = 0;
            foreach ($orders as $order) {
                $cutting += $order->cuttingCountOnStation($session->stationId);
            }
            if ($cutting === 0) {
                $free[] = $session;
            }
        }

        return $free;
    }

    /**
     * Cooked + CuttingGate открыт. FIFO + D-CUT-ORD.
     *
     * @param  list<OrderKitchenView>  $orders
     * @return list<array{order: OrderKitchenView, unit: WorkUnit}>
     */
    private function cookedCandidatesFifo(array $orders): array
    {
        $rows = [];
        foreach ($orders as $order) {
            if (! $order->isCuttingGateOpen()) {
                continue;
            }

            foreach ($order->units() as $unit) {
                if (
                    $unit->isActive()
                    && $unit->status() === WorkUnitStatus::Cooked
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

                // D-CUT-ORD: Ordinary раньше Hot
                $rank = static fn (WorkUnit $u): int => $u->class() === WorkUnitClass::Ordinary ? 0 : 1;
                $cmpClass = $rank($a['unit']) <=> $rank($b['unit']);
                if ($cmpClass !== 0) {
                    return $cmpClass;
                }

                return $a['unit']->id() <=> $b['unit']->id();
            },
        );

        return $rows;
    }
}
