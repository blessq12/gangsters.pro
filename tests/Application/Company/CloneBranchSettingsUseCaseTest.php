<?php

namespace Tests\Application\Company;

use App\Application\Branch\Command\CloneBranchCommercialSettingsUseCase;
use App\Application\Company\Command\CloneBranchSettingsUseCase;
use App\Application\Company\DTO\CloneBranchSettingsDto;
use App\Domain\Supporting\Branch\Entity\Branch;
use App\Domain\Supporting\Branch\Port\BranchCommercialRulesClonePort;
use App\Domain\Supporting\Branch\Port\BranchDeliveryConfigClonePort;
use App\Domain\Supporting\Branch\Repository\BranchRepository;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\ImmediateTransactionManager;

final class CloneBranchSettingsUseCaseTest extends TestCase
{
    public function test_facade_rejects_menu_copy(): void
    {
        $useCase = new CloneBranchSettingsUseCase(
            commercialClone: new CloneBranchCommercialSettingsUseCase(
                branches: $this->branchRepo([1, 2]),
                commercialRulesClone: $this->noopRules(),
                deliveryClone: $this->noopDelivery(),
            ),
            transaction: new ImmediateTransactionManager,
        );

        $this->expectException(\InvalidArgumentException::class);
        $useCase->execute(new CloneBranchSettingsDto(
            sourceBranchId: 1,
            targetBranchIds: [2],
            copyMenu: true,
            copyPromotions: false,
            copyDelivery: false,
            mode: 'overwrite',
        ));
    }

    public function test_facade_clones_commercial_blocks_without_menu(): void
    {
        $rules = new class implements BranchCommercialRulesClonePort
        {
            /** @var array<int, array<string, mixed>> */
            public array $imported = [];

            public function exportFlatFields(int $branchId): ?array
            {
                return $branchId === 1 ? ['gift_benefit_active' => true] : null;
            }

            public function importFlatFields(int $branchId, array $fields): void
            {
                $this->imported[$branchId] = $fields;
            }

            public function existsForBranch(int $branchId): bool
            {
                return isset($this->imported[$branchId]);
            }
        };

        $delivery = new class implements BranchDeliveryConfigClonePort
        {
            /** @var array<int, array<string, mixed>> */
            public array $imported = [];

            public function export(int $branchId): ?array
            {
                return $branchId === 1
                    ? ['min_order_amount_kopecks' => 1000, 'average_delivery_time_minutes' => 40, 'zones' => []]
                    : null;
            }

            public function import(int $branchId, array $snapshot): void
            {
                $this->imported[$branchId] = $snapshot;
            }

            public function existsForBranch(int $branchId): bool
            {
                return isset($this->imported[$branchId]);
            }
        };

        $useCase = new CloneBranchSettingsUseCase(
            commercialClone: new CloneBranchCommercialSettingsUseCase(
                branches: $this->branchRepo([1, 2]),
                commercialRulesClone: $rules,
                deliveryClone: $delivery,
            ),
            transaction: new ImmediateTransactionManager,
        );

        $result = $useCase->execute(new CloneBranchSettingsDto(
            sourceBranchId: 1,
            targetBranchIds: [2],
            copyMenu: false,
            copyPromotions: true,
            copyDelivery: true,
            mode: 'overwrite',
        ));

        $this->assertSame(0, $result['targets'][0]['menu']['copied']);
        $this->assertTrue($result['targets'][0]['structure']['skipped']);
        $this->assertSame('copied', $result['targets'][0]['promotions']['policy']);
        $this->assertSame('copied', $result['targets'][0]['delivery']);
        $this->assertArrayHasKey(2, $rules->imported);
        $this->assertArrayHasKey(2, $delivery->imported);
    }

    /**
     * @param  list<int>  $ids
     */
    private function branchRepo(array $ids): BranchRepository
    {
        return new class($ids) implements BranchRepository
        {
            /** @param  list<int>  $ids */
            public function __construct(private array $ids) {}

            public function findById(int $id): ?Branch
            {
                if (! in_array($id, $this->ids, true)) {
                    return null;
                }

                return new Branch(
                    id: $id,
                    companyId: Branch::DEFAULT_COMPANY_ID,
                    name: 'B'.$id,
                    isActive: true,
                    schedule: [],
                );
            }

            public function listByCompany(int $companyId): array
            {
                return [];
            }

            public function listPageByCompany(int $companyId, int $offset, int $limit): array
            {
                return [];
            }

            public function countByCompany(int $companyId): int
            {
                return 0;
            }

            public function save(Branch $branch): Branch
            {
                return $branch;
            }
        };
    }

    private function noopRules(): BranchCommercialRulesClonePort
    {
        return new class implements BranchCommercialRulesClonePort
        {
            public function exportFlatFields(int $branchId): ?array
            {
                return null;
            }

            public function importFlatFields(int $branchId, array $fields): void {}

            public function existsForBranch(int $branchId): bool
            {
                return false;
            }
        };
    }

    private function noopDelivery(): BranchDeliveryConfigClonePort
    {
        return new class implements BranchDeliveryConfigClonePort
        {
            public function export(int $branchId): ?array
            {
                return null;
            }

            public function import(int $branchId, array $snapshot): void {}

            public function existsForBranch(int $branchId): bool
            {
                return false;
            }
        };
    }
}
