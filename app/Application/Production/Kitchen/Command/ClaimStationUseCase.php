<?php

namespace App\Application\Production\Kitchen\Command;

use App\Application\Production\Kitchen\DTO\ClaimStationDto;
use App\Application\Production\Kitchen\KitchenFloorOrchestrator;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Domain\Core\Production\Repository\StationShiftRepository;
use App\Shared\Transaction\TransactionManager;

/** Посадка на станцию + раздача/refill по филиалу. */
final class ClaimStationUseCase
{
    public function __construct(
        private readonly StationShiftRepository $shifts,
        private readonly KitchenFloorOrchestrator $floor,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array{branch_id: int, station_id: int, category: string}
     */
    public function execute(ClaimStationDto $dto): array
    {
        return $this->transaction->run(function () use ($dto): array {
            if (trim($dto->accountNumber) === '') {
                throw new \InvalidArgumentException('Номер аккаунта обязателен.');
            }

            try {
                $this->shifts->claim(
                    $dto->branchId,
                    $dto->stationId,
                    $dto->category,
                    $dto->accountNumber,
                );
            } catch (\LogicException|\InvalidArgumentException $e) {
                throw new \InvalidArgumentException($e->getMessage(), 0, $e);
            }

            if ($dto->category === StationCategory::Cutter) {
                $this->floor->refillCutter($dto->branchId);
            } else {
                $this->floor->redispatchAllCook($dto->branchId);
                $this->floor->refillCutter($dto->branchId);
            }

            return [
                'branch_id' => $dto->branchId,
                'station_id' => $dto->stationId,
                'category' => $dto->category->value,
            ];
        });
    }
}
