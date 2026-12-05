<?php

namespace App\Domain\Core\Production\ValueObject;

use App\Domain\Core\Production\Enum\KitchenTicketLineStatus;
use DateTimeImmutable;

/**
 * Снимок позиции для кухни + статусы готовности/сборки.
 */
final class KitchenTicketLine
{
    private function __construct(
        private ?int $id,
        private readonly int $productId,
        private readonly string $name,
        private readonly int $quantity,
        private readonly bool $isHot,
        private readonly bool $packOnly,
        private readonly ?int $setId,
        private readonly ?string $setName,
        private readonly ?string $setRef,
        private readonly ?string $sizeCode,
        private readonly ?string $sizeLabel,
        private KitchenTicketLineStatus $status,
        private ?int $inProgressBy,
        private ?DateTimeImmutable $inProgressAt,
        private ?int $doneBy,
        private ?DateTimeImmutable $doneAt,
        private ?int $packedBy,
        private ?DateTimeImmutable $packedAt,
    ) {
        if ($this->productId < 1) {
            throw new \InvalidArgumentException('productId должен быть положительным.');
        }

        if (trim($this->name) === '') {
            throw new \InvalidArgumentException('Название позиции тикета обязательно.');
        }

        if ($this->quantity < 1) {
            throw new \InvalidArgumentException('Количество в тикете должно быть не меньше 1.');
        }

        if ($this->setId !== null && $this->setId < 1) {
            throw new \InvalidArgumentException('setId должен быть положительным.');
        }

        if ($this->setName !== null && trim($this->setName) === '') {
            throw new \InvalidArgumentException('setName не может быть пустым.');
        }

        if ($this->setRef !== null && trim($this->setRef) === '') {
            throw new \InvalidArgumentException('setRef не может быть пустым.');
        }

        if ($this->sizeCode !== null && trim($this->sizeCode) === '') {
            throw new \InvalidArgumentException('sizeCode не может быть пустым.');
        }

        if ($this->sizeLabel !== null && trim($this->sizeLabel) === '') {
            throw new \InvalidArgumentException('sizeLabel не может быть пустым.');
        }
    }

    public static function snapshot(
        int $productId,
        string $name,
        int $quantity,
        bool $isHot = false,
        ?int $setId = null,
        ?string $setName = null,
        ?string $setRef = null,
        ?string $sizeCode = null,
        ?string $sizeLabel = null,
    ): self {
        return new self(
            id: null,
            productId: $productId,
            name: $name,
            quantity: $quantity,
            isHot: $isHot,
            packOnly: false,
            setId: $setId,
            setName: $setName,
            setRef: $setRef,
            sizeCode: $sizeCode,
            sizeLabel: $sizeLabel,
            status: KitchenTicketLineStatus::Queued,
            inProgressBy: null,
            inProgressAt: null,
            doneBy: null,
            doneAt: null,
            packedBy: null,
            packedAt: null,
        );
    }


    /**
     * Комплектные: не кухня, сразу done — только сборка (pack).
     */
    public static function packOnlyComplement(
        int $productId,
        string $name,
        int $quantity,
        ?string $sizeCode = null,
        ?string $sizeLabel = null,
        ?DateTimeImmutable $at = null,
    ): self {
        $doneAt = $at ?? new DateTimeImmutable;

        return new self(
            id: null,
            productId: $productId,
            name: $name,
            quantity: $quantity,
            isHot: false,
            packOnly: true,
            setId: null,
            setName: null,
            setRef: null,
            sizeCode: $sizeCode,
            sizeLabel: $sizeLabel,
            status: KitchenTicketLineStatus::Done,
            inProgressBy: null,
            inProgressAt: null,
            doneBy: null,
            doneAt: $doneAt,
            packedBy: null,
            packedAt: null,
        );
    }

    public static function restore(
        ?int $id,
        int $productId,
        string $name,
        int $quantity,
        bool $isHot,
        KitchenTicketLineStatus $status,
        ?int $inProgressBy,
        ?DateTimeImmutable $inProgressAt,
        ?int $doneBy,
        ?DateTimeImmutable $doneAt,
        ?int $packedBy,
        ?DateTimeImmutable $packedAt,
        bool $packOnly = false,
        ?int $setId = null,
        ?string $setName = null,
        ?string $setRef = null,
        ?string $sizeCode = null,
        ?string $sizeLabel = null,
    ): self {
        return new self(
            id: $id,
            productId: $productId,
            name: $name,
            quantity: $quantity,
            isHot: $isHot,
            packOnly: $packOnly,
            setId: $setId,
            setName: $setName,
            setRef: $setRef,
            sizeCode: $sizeCode,
            sizeLabel: $sizeLabel,
            status: $status,
            inProgressBy: $inProgressBy,
            inProgressAt: $inProgressAt,
            doneBy: $doneBy,
            doneAt: $doneAt,
            packedBy: $packedBy,
            packedAt: $packedAt,
        );
    }

    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('id линии уже назначен.');
        }

        if ($id < 1) {
            throw new \InvalidArgumentException('id линии должен быть положительным.');
        }

        $this->id = $id;
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new \LogicException('Линия тикета ещё не сохранена.');
        }

        return $this->id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    public function productId(): int
    {
        return $this->productId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function isHot(): bool
    {
        return $this->isHot;
    }

    public function isPackOnly(): bool
    {
        return $this->packOnly;
    }

    public function setId(): ?int
    {
        return $this->setId;
    }

    public function setName(): ?string
    {
        return $this->setName;
    }

    public function setRef(): ?string
    {
        return $this->setRef;
    }

    public function sizeCode(): ?string
    {
        return $this->sizeCode !== null ? trim($this->sizeCode) : null;
    }

    public function sizeLabel(): ?string
    {
        return $this->sizeLabel !== null ? trim($this->sizeLabel) : null;
    }

    public function status(): KitchenTicketLineStatus
    {
        return $this->status;
    }

    public function inProgressBy(): ?int
    {
        return $this->inProgressBy;
    }

    public function inProgressAt(): ?DateTimeImmutable
    {
        return $this->inProgressAt;
    }

    public function doneBy(): ?int
    {
        return $this->doneBy;
    }

    public function doneAt(): ?DateTimeImmutable
    {
        return $this->doneAt;
    }

    public function packedBy(): ?int
    {
        return $this->packedBy;
    }

    public function packedAt(): ?DateTimeImmutable
    {
        return $this->packedAt;
    }

    public function isPacked(): bool
    {
        return $this->packedBy !== null && $this->packedAt !== null;
    }

    public function startWork(int $employeeId, ?DateTimeImmutable $at = null): void
    {
        if ($employeeId < 1) {
            throw new \InvalidArgumentException('employeeId должен быть положительным.');
        }

        if ($this->packOnly) {
            throw new \LogicException('Комплектную позицию не готовят на кухне.');
        }

        if ($this->status === KitchenTicketLineStatus::Cancelled) {
            throw new \LogicException('Отменённую позицию нельзя взять в работу.');
        }

        if ($this->status === KitchenTicketLineStatus::Done) {
            throw new \LogicException('Позиция уже приготовлена.');
        }

        if ($this->status === KitchenTicketLineStatus::InProgress) {
            throw new \LogicException(
                $this->inProgressBy === $employeeId
                    ? 'Позиция уже в вашей работе.'
                    : 'Позицию уже взял другой повар.',
            );
        }

        if ($this->status !== KitchenTicketLineStatus::Queued) {
            throw new \LogicException('Взять в работу можно только позицию из очереди.');
        }

        $this->status = KitchenTicketLineStatus::InProgress;
        $this->inProgressBy = $employeeId;
        $this->inProgressAt = $at ?? new DateTimeImmutable;
    }

    public function markDone(int $employeeId, ?DateTimeImmutable $at = null): void
    {
        if ($employeeId < 1) {
            throw new \InvalidArgumentException('employeeId должен быть положительным.');
        }

        if ($this->packOnly) {
            throw new \LogicException('Комплектную позицию не готовят на кухне.');
        }

        if ($this->status === KitchenTicketLineStatus::Cancelled) {
            throw new \LogicException('Отменённую позицию нельзя приготовить.');
        }

        if ($this->status === KitchenTicketLineStatus::Done) {
            throw new \LogicException('Позиция уже приготовлена.');
        }

        if ($this->status === KitchenTicketLineStatus::Queued) {
            throw new \LogicException('Сначала возьми позицию в работу.');
        }

        if ($this->status !== KitchenTicketLineStatus::InProgress) {
            throw new \LogicException('Готовой можно отметить только позицию в работе.');
        }

        if ($this->inProgressBy !== $employeeId) {
            throw new \LogicException('Готовой можно отметить только свою позицию.');
        }

        $this->status = KitchenTicketLineStatus::Done;
        $this->doneBy = $employeeId;
        $this->doneAt = $at ?? new DateTimeImmutable;
    }

    /**
     * Deprecated complete(): queued → done без claim. Не трогает in_progress чужих линий.
     */
    public function forceDoneFromQueued(int $employeeId, ?DateTimeImmutable $at = null): void
    {
        if ($employeeId < 1) {
            throw new \InvalidArgumentException('employeeId должен быть положительным.');
        }

        if ($this->status !== KitchenTicketLineStatus::Queued) {
            return;
        }

        $this->status = KitchenTicketLineStatus::Done;
        $this->doneBy = $employeeId;
        $this->doneAt = $at ?? new DateTimeImmutable;
    }

    public function markPacked(int $employeeId, ?DateTimeImmutable $at = null): void
    {
        if ($employeeId < 1) {
            throw new \InvalidArgumentException('employeeId должен быть положительным.');
        }

        if ($this->status !== KitchenTicketLineStatus::Done) {
            throw new \LogicException('Собрать можно только приготовленную позицию.');
        }

        if ($this->isPacked()) {
            throw new \LogicException('Позиция уже собрана.');
        }

        $this->packedBy = $employeeId;
        $this->packedAt = $at ?? new DateTimeImmutable;
    }

    public function markCancelled(): void
    {
        if ($this->status === KitchenTicketLineStatus::Cancelled) {
            return;
        }

        $this->status = KitchenTicketLineStatus::Cancelled;
        $this->inProgressBy = null;
        $this->inProgressAt = null;
        $this->doneBy = null;
        $this->doneAt = null;
        $this->packedBy = null;
        $this->packedAt = null;
    }
}
