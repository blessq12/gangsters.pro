<?php

namespace App\Infrastructure\Production\Support;

/**
 * Cutover-флаг кухни: off | parallel | instead.
 * Default OFF. Legacy KITCHEN_TOBE_ENABLED=true → parallel.
 *
 * INSTEAD без order_status_bridge = production NO-GO (OD-ORDER-MAP OPEN).
 */
final class KitchenToBeFlag
{
    /**
     * @param  KitchenToBeMode|bool|string|null  $forced  null = читать config
     */
    public function __construct(
        private readonly KitchenToBeMode|bool|string|null $forced = null,
    ) {}

    public function mode(): KitchenToBeMode
    {
        if ($this->forced !== null) {
            return KitchenToBeMode::normalize($this->forced);
        }

        if (! function_exists('config')) {
            return KitchenToBeMode::Off;
        }

        try {
            $mode = config('kitchen.tobe_mode', 'off');

            return KitchenToBeMode::normalize($mode);
        } catch (\Throwable) {
            return KitchenToBeMode::Off;
        }
    }

    /** To-be API/listeners активны (parallel|instead). BC для шагов 10–12. */
    public function enabled(): bool
    {
        return $this->runsTobeFlow();
    }

    public function isOff(): bool
    {
        return $this->mode() === KitchenToBeMode::Off;
    }

    public function isParallel(): bool
    {
        return $this->mode() === KitchenToBeMode::Parallel;
    }

    public function isInstead(): bool
    {
        return $this->mode() === KitchenToBeMode::Instead;
    }

    public function runsTobeFlow(): bool
    {
        return $this->isParallel() || $this->isInstead();
    }

    /** As-is KitchenTicket create/cancel/resync и ticket→Order статусы. */
    public function runsTicketFlow(): bool
    {
        return ! $this->isInstead();
    }

    /** OD-WO: списание на WorkUnitCooked. */
    public function writeOffOnUnitCooked(): bool
    {
        return $this->runsTobeFlow();
    }

    /** OD-WO: списание на KitchenTicketCompleted (OFF/PARALLEL). */
    public function writeOffOnTicketCompleted(): bool
    {
        return $this->runsTicketFlow();
    }

    /**
     * Заготовка OD-ORDER-MAP: мост гейтов→Order только если явно включён.
     * Default false → INSTEAD = production NO-GO.
     */
    public function orderStatusBridgeEnabled(): bool
    {
        if (! function_exists('config')) {
            return false;
        }

        try {
            return (bool) config('kitchen.order_status_bridge', false);
        } catch (\Throwable) {
            return false;
        }
    }

    /** INSTEAD без закрытого/включённого order map — нельзя в прод. */
    public function insteadBlockedByOrderMap(): bool
    {
        return $this->isInstead() && ! $this->orderStatusBridgeEnabled();
    }
}
