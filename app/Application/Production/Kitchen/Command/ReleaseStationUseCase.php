<?php

namespace App\Application\Production\Kitchen\Command;

use App\Application\Production\Kitchen\DTO\ReleaseStationDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Repository\StationShiftRepository;
use App\Shared\Transaction\TransactionManager;

/** Уход со станции: auto-return + dispatch/refill. */
final class ReleaseStationUseCase
{
    public function __construct(
        private readonly StationShiftRepository $shifts,
        private readonly KitchenFloorOrchestrator $floor,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array{branch_id: int, station_id: int, released_category: string|null}
     */
    public function execute(ReleaseStationDto $dto): array
    {
        return $this->transaction->run(function () use ($dto): array {
            $category = $this->shifts->release($dto->branchId, $dto->stationId);
            if ($category === null) {
                return [
                    'branch_id' => $dto->branchId,
                    'station_id' => $dto->stationId,
                    'released_category' => null,
                ];
            }

            if ($category === StationCategory::Cutter) {
                $this->floor->onCutterStationLeft($dto->branchId, $dto->stationId);
            } elseif ($category === StationCategory::Ordinary) {
                $this->floor->onCookStationLeft(
                    $dto->branchId,
                    WorkUnitClass::Ordinary,
                    $dto->stationId,
                );
            } else {
                $this->floor->onCookStationLeft(
                    $dto->branchId,
                    WorkUnitClass::Hot,
                    $dto->stationId,
                );
            }

            return [
                'branch_id' => $dto->branchId,
                'station_id' => $dto->stationId,
                'released_category' => $category->value,
            ];
        });
    }
}
