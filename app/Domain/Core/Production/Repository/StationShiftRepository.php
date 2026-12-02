<?php

namespace App\Domain\Core\Production\Repository;

use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\ValueObject\CookStationSession;
use App\Domain\Core\Production\ValueObject\CutterStationSession;

/**
 * Смены станций филиала (claim/release). Persistence — шаг 09.
 */
interface StationShiftRepository
{
    public function claim(
        int $branchId,
        int $stationId,
        StationCategory $category,
        string $accountNumber,
    ): void;

    /**
     * @return StationCategory|null категория снятой сессии
     */
    public function release(int $branchId, int $stationId): ?StationCategory;

    public function findCategory(int $branchId, int $stationId): ?StationCategory;

    /**
     * @return list<CookStationSession>
     */
    public function activeCookSessions(int $branchId, StationCategory $category): array;

    /**
     * @return list<CutterStationSession>
     */
    public function activeCutterSessions(int $branchId): array;
}
