<?php

namespace App\Domain\Core\Delivery\Routing\Entity;

use App\Domain\Core\Delivery\Event\OrderAddedToRoute;
use App\Domain\Core\Delivery\Event\RouteSheetTaken;
use App\Domain\Core\Delivery\Event\RouteStopSettled;
use App\Domain\Core\Delivery\Routing\Enum\RouteSheetStatus;
use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;
use App\Shared\ValueObject\PhaseMarks;
use DateTimeImmutable;

final class RouteSheet
{
    /**
     * @param  list<RouteStop>  $stops
     * @param  list<object>  $domainEvents
     */
    private function __construct(
        private ?int $id,
        private readonly int $branchId,
        private readonly RouteSheetStatus $status,
        private readonly array $stops,
        private readonly ?int $courierId,
        private readonly PhaseMarks $phaseMarks = new PhaseMarks([]),
        private array $domainEvents = [],
    ) {}

    /**
     * Выпуск листа филиала.
     *
     * @param  list<int>  $orderIds
     */
    public static function release(int $branchId, array $orderIds): self
    {
        if ($branchId < 1) {
            throw new \InvalidArgumentException('branchId маршрутного листа должен быть положительным.');
        }
        if ($orderIds === []) {
            throw new \InvalidArgumentException('В маршрутном листе нет заказов.');
        }

        $stops = [];
        foreach (array_values($orderIds) as $index => $orderId) {
            $orderId = (int) $orderId;
            if ($orderId < 1) {
                throw new \InvalidArgumentException('orderId в остановке должен быть положительным.');
            }

            $stops[] = new RouteStop(
                orderId: $orderId,
                position: $index + 1,
                outcome: RouteStopOutcome::Pending,
                reason: '',
            );
        }

        return new self(null, $branchId, RouteSheetStatus::Released, $stops, null, PhaseMarks::empty());
    }

    /**
     * @param  list<RouteStop>  $stops
     * @param  PhaseMarks|array<string, mixed>|null  $phaseMarks
     */
    public static function restore(
        int $id,
        int $branchId,
        RouteSheetStatus|string $status,
        array $stops,
        ?int $courierId = null,
        PhaseMarks|array|null $phaseMarks = null,
    ): self {
        return new self(
            $id,
            $branchId,
            self::normalizeStatus($status),
            $stops,
            $courierId,
            $phaseMarks instanceof PhaseMarks
                ? $phaseMarks
                : PhaseMarks::fromArray($phaseMarks),
        );
    }

    public function branchId(): int
    {
        return $this->branchId;
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new \LogicException('Маршрутный лист ещё не сохранён.');
        }

        return $this->id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    /**
     * Факт выпуска листа и добавления заказов в маршрут — когда лист получает идентичность.
     */
    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('id уже назначен.');
        }

        $this->id = $id;

        if ($this->status === RouteSheetStatus::Released) {
            foreach ($this->stops as $stop) {
                $this->domainEvents[] = new OrderAddedToRoute(
                    orderId: $stop->orderId(),
                    routeSheetId: $id,
                );
            }
        }
    }

    public function status(): RouteSheetStatus
    {
        return $this->status;
    }

    public function courierId(): ?int
    {
        return $this->courierId;
    }

    public function phaseMarks(): PhaseMarks
    {
        return $this->phaseMarks;
    }

    /**
     * @return list<RouteStop>
     */
    public function stops(): array
    {
        return $this->stops;
    }

    /**
     * Назначить курьера на выпущенный лист. Статус остаётся released, без RouteSheetTaken.
     */
    public function assignCourier(int $courierId): self
    {
        if ($this->status !== RouteSheetStatus::Released) {
            throw new \InvalidArgumentException('Курьера можно назначить только на выпущенный лист.');
        }

        if ($courierId < 1) {
            throw new \InvalidArgumentException('courierId должен быть положительным.');
        }

        if ($this->courierId !== null && $this->courierId !== $courierId) {
            throw new \InvalidArgumentException('На этот лист уже назначен другой курьер.');
        }

        if ($this->courierId === $courierId) {
            return $this;
        }

        return new self(
            $this->id,
            $this->branchId,
            RouteSheetStatus::Released,
            $this->stops,
            $courierId,
            $this->phaseMarks,
            $this->domainEvents,
        );
    }

    /**
     * Старт маршрута: released → in_delivery + RouteSheetTaken.
     * Если курьер уже назначен — взять может только он.
     */
    public function take(int $courierId, ?int $actorEmployeeId = null): self
    {
        if ($this->status !== RouteSheetStatus::Released) {
            throw new \InvalidArgumentException('Этот лист нельзя взять в доставку.');
        }

        if ($courierId < 1) {
            throw new \InvalidArgumentException('courierId должен быть положительным.');
        }

        if ($this->courierId !== null && $this->courierId !== $courierId) {
            throw new \InvalidArgumentException('Лист назначен другому курьеру.');
        }

        $orderIds = array_map(
            static fn (RouteStop $stop): int => $stop->orderId(),
            $this->stops,
        );

        $takenAt = new DateTimeImmutable;

        return new self(
            $this->id,
            $this->branchId,
            RouteSheetStatus::InDelivery,
            $this->stops,
            $courierId,
            $this->phaseMarks->markOnce('taken', $takenAt),
            [...$this->domainEvents, new RouteSheetTaken(
                routeSheetId: $this->id(),
                orderIds: $orderIds,
                courierId: $courierId,
                actorEmployeeId: $actorEmployeeId,
            )],
        );
    }

    public function settle(
        int $orderId,
        RouteStopOutcome|string $outcome,
        string $reason,
        ?string $paymentMethod = null,
        ?int $authorEmployeeId = null,
    ): self {
        if ($this->status !== RouteSheetStatus::InDelivery) {
            throw new \InvalidArgumentException('Статусы ставятся на листе, который курьер уже взял.');
        }

        $normalizedOutcome = RouteStop::normalizeOutcome($outcome);
        if (! in_array($normalizedOutcome, [RouteStopOutcome::Delivered, RouteStopOutcome::WrittenOff], true)) {
            throw new \InvalidArgumentException('Недопустимый исход остановки.');
        }

        $reason = trim($reason);
        if ($normalizedOutcome === RouteStopOutcome::WrittenOff && $reason === '') {
            throw new \InvalidArgumentException('Нужна причина списания заказа.');
        }

        $paymentMethod = $paymentMethod !== null ? trim($paymentMethod) : null;
        if ($normalizedOutcome === RouteStopOutcome::Delivered && ($paymentMethod === null || $paymentMethod === '')) {
            throw new \InvalidArgumentException('Укажи способ оплаты при выдаче.');
        }

        $found = false;
        $stops = [];
        $settledAt = new DateTimeImmutable;
        foreach ($this->stops as $stop) {
            if ($stop->orderId() !== $orderId) {
                $stops[] = $stop;

                continue;
            }
            if ($stop->outcome() !== RouteStopOutcome::Pending) {
                throw new \InvalidArgumentException('По этой остановке статус уже стоит.');
            }
            $found = true;
            $stops[] = $stop->withOutcome(
                $normalizedOutcome,
                $normalizedOutcome === RouteStopOutcome::WrittenOff ? $reason : '',
                $settledAt,
            );
        }

        if (! $found) {
            throw new \InvalidArgumentException('Этого заказа нет в маршрутном листе.');
        }

        return new self(
            $this->id,
            $this->branchId,
            $this->status,
            $stops,
            $this->courierId,
            $this->phaseMarks,
            [...$this->domainEvents, new RouteStopSettled(
                routeSheetId: $this->id(),
                orderId: $orderId,
                outcome: $normalizedOutcome->value,
                reason: $normalizedOutcome === RouteStopOutcome::WrittenOff ? $reason : null,
                paymentMethod: $normalizedOutcome === RouteStopOutcome::Delivered ? $paymentMethod : null,
                authorEmployeeId: $authorEmployeeId,
            )],
        );
    }

    /**
     * Заказ отменён: остановка помечается отменённой, лист остаётся.
     * Событий нет — by design: отмена пришла из Order.
     */
    public function cancelStop(int $orderId): self
    {
        if (! in_array($this->status, [RouteSheetStatus::Released, RouteSheetStatus::InDelivery], true)) {
            throw new \InvalidArgumentException('Лист уже закрыт.');
        }

        $found = false;
        $stops = [];
        foreach ($this->stops as $stop) {
            if ($stop->orderId() !== $orderId || $stop->outcome() !== RouteStopOutcome::Pending) {
                $stops[] = $stop;

                continue;
            }
            $found = true;
            $stops[] = $stop->withOutcome(RouteStopOutcome::Cancelled);
        }

        if (! $found) {
            throw new \InvalidArgumentException('Этого заказа нет среди ожидающих остановок листа.');
        }

        return new self(
            $this->id,
            $this->branchId,
            $this->status,
            $stops,
            $this->courierId,
            $this->phaseMarks,
            $this->domainEvents,
        );
    }

    /**
     * Завершить лист. Без domain event — нет внешних consumer’ов (YAGNI RouteSheetCompleted).
     */
    public function complete(): self
    {
        if ($this->status !== RouteSheetStatus::InDelivery) {
            throw new \InvalidArgumentException('Завершить можно только лист в доставке.');
        }

        foreach ($this->stops as $stop) {
            if ($stop->outcome() === RouteStopOutcome::Pending) {
                throw new \InvalidArgumentException('Сначала проставьте статус по каждой остановке.');
            }
        }

        $completedAt = new DateTimeImmutable;

        return new self(
            $this->id,
            $this->branchId,
            RouteSheetStatus::Completed,
            $this->stops,
            $this->courierId,
            $this->phaseMarks->markOnce('completed', $completedAt),
            $this->domainEvents,
        );
    }

    /**
     * Закрывает лист, если нет pending; иначе возвращает $this. Без события.
     */
    public function tryComplete(): self
    {
        if ($this->status !== RouteSheetStatus::InDelivery) {
            return $this;
        }

        foreach ($this->stops as $stop) {
            if ($stop->outcome() === RouteStopOutcome::Pending) {
                return $this;
            }
        }

        return $this->complete();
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

    private static function normalizeStatus(RouteSheetStatus|string $status): RouteSheetStatus
    {
        if ($status instanceof RouteSheetStatus) {
            return $status;
        }

        return RouteSheetStatus::from($status);
    }
}
