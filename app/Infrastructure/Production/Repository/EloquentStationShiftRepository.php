<?php

namespace App\Infrastructure\Production\Repository;

use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Repository\StationShiftRepository;
use App\Domain\Core\Production\ValueObject\CookStationSession;
use App\Domain\Core\Production\ValueObject\CutterStationSession;
use App\Infrastructure\Production\Model\StationShiftModel;
use DateTimeImmutable;

final class EloquentStationShiftRepository implements StationShiftRepository
{
    public function claim(
        int $branchId,
        int $stationId,
        StationCategory $category,
        string $accountNumber,
    ): void {
        if ($branchId < 1 || $stationId < 1) {
            throw new \InvalidArgumentException('branchId/stationId должны быть положительными.');
        }

        if (trim($accountNumber) === '') {
            throw new \InvalidArgumentException('Номер аккаунта обязателен.');
        }

        $existing = StationShiftModel::query()
            ->where('branch_id', $branchId)
            ->where('station_id', $stationId)
            ->first();

        if ($existing instanceof StationShiftModel) {
            throw new \LogicException('Станция уже занята.');
        }

        StationShiftModel::query()->create([
            'branch_id' => $branchId,
            'station_id' => $stationId,
            'category' => $category->value,
            'account_number' => $accountNumber,
            'claimed_at' => (new DateTimeImmutable)->format('Y-m-d H:i:s'),
        ]);
    }

    public function release(int $branchId, int $stationId): ?StationCategory
    {
        $row = StationShiftModel::query()
            ->where('branch_id', $branchId)
            ->where('station_id', $stationId)
            ->first();

        if (! $row instanceof StationShiftModel) {
            return null;
        }

        $category = StationCategory::from((string) $row->category);
        $row->delete();

        return $category;
    }

    public function findCategory(int $branchId, int $stationId): ?StationCategory
    {
        $row = StationShiftModel::query()
            ->where('branch_id', $branchId)
            ->where('station_id', $stationId)
            ->first();

        if (! $row instanceof StationShiftModel) {
            return null;
        }

        return StationCategory::from((string) $row->category);
    }

    public function activeCookSessions(int $branchId, StationCategory $category): array
    {
        if ($category === StationCategory::Cutter) {
            return [];
        }

        return StationShiftModel::query()
            ->where('branch_id', $branchId)
            ->where('category', $category->value)
            ->orderBy('station_id')
            ->get()
            ->map(static fn (StationShiftModel $row): CookStationSession => new CookStationSession(
                (int) $row->station_id,
                StationCategory::from((string) $row->category),
            ))
            ->all();
    }

    public function activeCutterSessions(int $branchId): array
    {
        return StationShiftModel::query()
            ->where('branch_id', $branchId)
            ->where('category', StationCategory::Cutter->value)
            ->orderBy('station_id')
            ->get()
            ->map(static fn (StationShiftModel $row): CutterStationSession => new CutterStationSession(
                (int) $row->station_id,
            ))
            ->all();
    }
}
