<?php

namespace App\Domain\Core\Delivery\Routing\Entity;

use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;
use App\Shared\ValueObject\PhaseMarks;
use DateTimeImmutable;

/**
 * Остановка маршрутного листа: заказ + исход + phase_marks (write-once).
 */
final class RouteStop
{
    public function __construct(
        private readonly int $orderId,
        private readonly int $position,
        private readonly RouteStopOutcome $outcome,
        private readonly string $reason,
        private readonly PhaseMarks $phaseMarks = new PhaseMarks([]),
    ) {
        if ($this->orderId < 1) {
            throw new \InvalidArgumentException('orderId должен быть положительным.');
        }

        if ($this->position < 1) {
            throw new \InvalidArgumentException('position должен быть положительным.');
        }
    }

    public function orderId(): int
    {
        return $this->orderId;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function outcome(): RouteStopOutcome
    {
        return $this->outcome;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function phaseMarks(): PhaseMarks
    {
        return $this->phaseMarks;
    }

    public function withOutcome(
        RouteStopOutcome|string $outcome,
        string $reason = '',
        ?DateTimeImmutable $settledAt = null,
    ): self {
        $normalized = self::normalizeOutcome($outcome);
        $marks = $this->phaseMarks;
        if (in_array($normalized, [RouteStopOutcome::Delivered, RouteStopOutcome::WrittenOff, RouteStopOutcome::Cancelled], true)) {
            $marks = $marks->markOnce('settled', $settledAt);
        }

        return new self(
            $this->orderId,
            $this->position,
            $normalized,
            $reason,
            $marks,
        );
    }

    public static function normalizeOutcome(RouteStopOutcome|string $outcome): RouteStopOutcome
    {
        if ($outcome instanceof RouteStopOutcome) {
            return $outcome;
        }

        return RouteStopOutcome::from($outcome);
    }
}
