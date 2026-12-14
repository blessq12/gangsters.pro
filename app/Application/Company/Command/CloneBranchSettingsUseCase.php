<?php

namespace App\Application\Company\Command;

use App\Application\Branch\Command\CloneBranchCommercialSettingsUseCase;
use App\Application\Company\DTO\CloneBranchSettingsDto;
use App\Shared\Transaction\TransactionManager;

/**
 * Фасад клонирования настроек филиала: promotions/delivery.
 * Menu/catalog больше не клонируется между филиалами (один каталог сети).
 */
final class CloneBranchSettingsUseCase
{
    public function __construct(
        private readonly CloneBranchCommercialSettingsUseCase $commercialClone,
        private readonly TransactionManager $transaction,
    ) {}

    /**
     * @return array{
     *     source_branch_id: int,
     *     mode: string,
     *     targets: list<array{
     *         branch_id: int,
     *         menu: array{copied: int, skipped: int},
     *         structure: array{categories: int, tags: int, sets: int, skipped: bool},
     *         promotions: array{policy: string, roles_copied: int, roles_skipped: int},
     *         delivery: string
     *     }>
     * }
     */
    public function execute(CloneBranchSettingsDto $dto): array
    {
        if ($dto->copyMenu) {
            throw new \InvalidArgumentException(
                'Клонирование меню снято: каталог общий на сеть. Копируй promotions/delivery.',
            );
        }
        if (! $dto->copyPromotions && ! $dto->copyDelivery) {
            throw new \InvalidArgumentException('Выбери хотя бы один блок для копирования.');
        }

        $mode = trim($dto->mode) === '' ? 'overwrite' : trim($dto->mode);

        return $this->transaction->run(function () use ($dto, $mode): array {
            $commercialByBranch = [];
            foreach ($this->commercialClone->execute(
                sourceBranchId: $dto->sourceBranchId,
                targetBranchIds: $dto->targetBranchIds,
                mode: $mode,
                copyPromotions: $dto->copyPromotions,
                copyDelivery: $dto->copyDelivery,
            ) as $row) {
                $commercialByBranch[$row['branch_id']] = [
                    'promotions' => $row['promotions'],
                    'delivery' => $row['delivery'],
                ];
            }

            $results = [];
            foreach (array_keys($commercialByBranch) as $targetId) {
                $commercial = $commercialByBranch[$targetId];
                $results[] = [
                    'branch_id' => $targetId,
                    'menu' => ['copied' => 0, 'skipped' => 0],
                    'structure' => ['categories' => 0, 'tags' => 0, 'sets' => 0, 'skipped' => true],
                    'promotions' => $commercial['promotions'],
                    'delivery' => $commercial['delivery'],
                ];
            }

            return [
                'source_branch_id' => $dto->sourceBranchId,
                'mode' => $mode,
                'targets' => $results,
            ];
        });
    }
}
