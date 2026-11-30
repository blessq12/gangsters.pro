<?php

namespace App\Domain\Core\Delivery\Routing\Entity;

use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;

/**
 * Остановка маршрутного листа: заказ + исход.
 */
final class RouteStop
{
    public function __construct(
        private readonly int $orderId,
        private readonly int $position,
        private readonly RouteStopOutcome $outcome,
        private readonly string $reason,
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

    public function withOutcome(RouteStopOutcome|string $outcome, string $reason = ''): self
    {
        return new self(
            $this->orderId,
            $this->position,
            self::normalizeOutcome($outcome),
            $reason,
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
