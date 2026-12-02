<?php

namespace App\Domain\Core\Production\ValueObject;

/**
 * Активная сессия станции Нарезчик для CutterDispatchPolicy.
 */
final readonly class CutterStationSession
{
    public function __construct(
        public int $stationId,
    ) {
        if ($this->stationId < 1) {
            throw new \InvalidArgumentException('stationId должен быть положительным.');
        }
    }
}
