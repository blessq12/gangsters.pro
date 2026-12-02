<?php

namespace App\Domain\Core\Production\Entity;

use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Enum\WorkUnitStatus;

/**
 * Единица нагрузки кухни: 1 шт. товара с классом Ordinary|Hot (to-be).
 * Мутирует только через OrderKitchenView.
 */
final class WorkUnit
{
    private function __construct(
        private readonly string $id,
        private readonly int $productId,
        private readonly string $name,
        private readonly WorkUnitClass $class,
        private WorkUnitStatus $status,
        private ?int $stationId,
        private ?string $batchId,
    ) {}

    public static function birth(
        string $id,
        int $productId,
        string $name,
        WorkUnitClass $class,
    ): self {
        if ($id === '') {
            throw new \InvalidArgumentException('id единицы обязателен.');
        }

        if ($productId < 1) {
            throw new \InvalidArgumentException('productId должен быть положительным.');
        }

        if (trim($name) === '') {
            throw new \InvalidArgumentException('Название единицы обязательно.');
        }

        return new self(
            id: $id,
            productId: $productId,
            name: $name,
            class: $class,
            status: WorkUnitStatus::Waiting,
            stationId: null,
            batchId: null,
        );
    }

    public static function restore(
        string $id,
        int $productId,
        string $name,
        WorkUnitClass $class,
        WorkUnitStatus $status,
        ?int $stationId,
        ?string $batchId,
    ): self {
        if ($id === '') {
            throw new \InvalidArgumentException('id единицы обязателен.');
        }

        if ($productId < 1) {
            throw new \InvalidArgumentException('productId должен быть положительным.');
        }

        if (trim($name) === '') {
            throw new \InvalidArgumentException('Название единицы обязательно.');
        }

        return new self(
            id: $id,
            productId: $productId,
            name: $name,
            class: $class,
            status: $status,
            stationId: $stationId,
            batchId: $batchId,
        );
    }

    public function id(): string
    {
        return $this->id;
    }

    public function productId(): int
    {
        return $this->productId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function class(): WorkUnitClass
    {
        return $this->class;
    }

    public function status(): WorkUnitStatus
    {
        return $this->status;
    }

    public function stationId(): ?int
    {
        return $this->stationId;
    }

    public function batchId(): ?string
    {
        return $this->batchId;
    }

    public function isActive(): bool
    {
        return $this->status !== WorkUnitStatus::Cancelled;
    }

    public function assign(int $stationId, string $batchId): void
    {
        if ($this->status !== WorkUnitStatus::Waiting) {
            throw new \LogicException('Назначить можно только единицу в Waiting.');
        }

        if ($stationId < 1) {
            throw new \InvalidArgumentException('stationId должен быть положительным.');
        }

        if ($batchId === '') {
            throw new \InvalidArgumentException('batchId обязателен.');
        }

        $this->status = WorkUnitStatus::Assigned;
        $this->stationId = $stationId;
        $this->batchId = $batchId;
    }

    public function markCooked(int $stationId): void
    {
        if ($this->status !== WorkUnitStatus::Assigned) {
            throw new \LogicException('Приготовить можно только Assigned.');
        }

        if ($this->stationId !== $stationId) {
            throw new \LogicException('Единицу можно приготовить только на своей станции.');
        }

        $this->status = WorkUnitStatus::Cooked;
        $this->stationId = null;
        $this->batchId = null;
    }

    public function returnToWaiting(): void
    {
        if ($this->status !== WorkUnitStatus::Assigned) {
            throw new \LogicException('Автовозврат только для Assigned.');
        }

        $this->status = WorkUnitStatus::Waiting;
        $this->stationId = null;
        $this->batchId = null;
    }

    public function startCutting(int $cutterStationId): void
    {
        if ($this->status !== WorkUnitStatus::Cooked) {
            throw new \LogicException('В нарезку можно взять только Cooked.');
        }

        if ($cutterStationId < 1) {
            throw new \InvalidArgumentException('cutterStationId должен быть положительным.');
        }

        $this->status = WorkUnitStatus::Cutting;
        $this->stationId = $cutterStationId;
        $this->batchId = null;
    }

    public function markPacked(int $cutterStationId): void
    {
        if ($this->status !== WorkUnitStatus::Cutting) {
            throw new \LogicException('Упаковать можно только Cutting.');
        }

        if ($this->stationId !== $cutterStationId) {
            throw new \LogicException('Упаковать можно только на станции нарезки единицы.');
        }

        $this->status = WorkUnitStatus::Packed;
        $this->stationId = null;
        $this->batchId = null;
    }

    /** DEFAULT D-CUT-RETURN (не закрытый OD): Cutting → Cooked при уходе нарезчика. */
    public function returnFromCuttingToCooked(): void
    {
        if ($this->status !== WorkUnitStatus::Cutting) {
            throw new \LogicException('Возврат с нарезки только для Cutting.');
        }

        $this->status = WorkUnitStatus::Cooked;
        $this->stationId = null;
        $this->batchId = null;
    }

    public function cancel(): void
    {
        if ($this->status === WorkUnitStatus::Packed) {
            throw new \LogicException('Packed нельзя отменить обычной отменой (нужен resync / OD-RESYNC).');
        }

        if ($this->status === WorkUnitStatus::Cancelled) {
            return;
        }

        $this->status = WorkUnitStatus::Cancelled;
        $this->stationId = null;
        $this->batchId = null;
    }

    /** Скелет resync: сброс в т.ч. Packed (политика идентичности — OD-RESYNC). */
    public function cancelForResync(): void
    {
        if ($this->status === WorkUnitStatus::Cancelled) {
            return;
        }

        $this->status = WorkUnitStatus::Cancelled;
        $this->stationId = null;
        $this->batchId = null;
    }

    public function isAtLeastCookedOnSuccessPath(): bool
    {
        return in_array(
            $this->status,
            [WorkUnitStatus::Cooked, WorkUnitStatus::Cutting, WorkUnitStatus::Packed],
            true,
        );
    }
}
