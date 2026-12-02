<?php

namespace Tests\Application\Production\Kitchen\Support;

use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Repository\StationShiftRepository;
use App\Domain\Core\Production\ValueObject\CookStationSession;
use App\Domain\Core\Production\ValueObject\CutterStationSession;

final class InMemoryStationShiftRepository implements StationShiftRepository
{
    /** @var array<string, array{category: StationCategory, account: string}> */
    private array $sessions = [];

    public function claim(
        int $branchId,
        int $stationId,
        StationCategory $category,
        string $accountNumber,
    ): void {
        $key = $this->key($branchId, $stationId);
        if (isset($this->sessions[$key])) {
            throw new \LogicException('Станция уже занята.');
        }

        $this->sessions[$key] = [
            'category' => $category,
            'account' => $accountNumber,
        ];
    }

    public function release(int $branchId, int $stationId): ?StationCategory
    {
        $key = $this->key($branchId, $stationId);
        if (! isset($this->sessions[$key])) {
            return null;
        }

        $category = $this->sessions[$key]['category'];
        unset($this->sessions[$key]);

        return $category;
    }

    public function findCategory(int $branchId, int $stationId): ?StationCategory
    {
        return $this->sessions[$this->key($branchId, $stationId)]['category'] ?? null;
    }

    public function activeCookSessions(int $branchId, StationCategory $category): array
    {
        if ($category === StationCategory::Cutter) {
            return [];
        }

        $out = [];
        foreach ($this->sessions as $key => $row) {
            if (! str_starts_with($key, $branchId.':')) {
                continue;
            }
            if ($row['category'] !== $category) {
                continue;
            }
            $stationId = (int) substr($key, strlen((string) $branchId) + 1);
            $out[] = new CookStationSession($stationId, $category);
        }

        return $out;
    }

    public function activeCutterSessions(int $branchId): array
    {
        $out = [];
        foreach ($this->sessions as $key => $row) {
            if (! str_starts_with($key, $branchId.':')) {
                continue;
            }
            if ($row['category'] !== StationCategory::Cutter) {
                continue;
            }
            $stationId = (int) substr($key, strlen((string) $branchId) + 1);
            $out[] = new CutterStationSession($stationId);
        }

        return $out;
    }

    private function key(int $branchId, int $stationId): string
    {
        return $branchId.':'.$stationId;
    }
}
