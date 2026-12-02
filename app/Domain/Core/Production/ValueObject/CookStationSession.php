<?php

namespace App\Domain\Core\Production\ValueObject;

use App\Domain\Core\Production\Enum\StationCategory;

/**
 * Активная сессия станции готовки (Ordinary|Hot) для политики раздачи.
 * Cutter сюда не входит (шаг 07).
 */
final readonly class CookStationSession
{
    public function __construct(
        public int $stationId,
        public StationCategory $category,
    ) {
        if ($this->stationId < 1) {
            throw new \InvalidArgumentException('stationId должен быть положительным.');
        }

        if ($this->category === StationCategory::Cutter) {
            throw new \InvalidArgumentException('Сессия готовки не может быть Cutter.');
        }
    }
}
