<?php

namespace Tests\Application\Order;

use App\Application\Order\Checkout\FormOrderCommercialRules;
use App\Domain\Core\Order\Entity\OrderCommercialRules;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Port\OrderBranchCommercialRulesPort;
use App\Domain\Core\Order\Port\OrderBranchMenuSnapshotPort;
use App\Domain\Core\Order\ValueObject\OrderLine;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * factsFor: набор → rolls_per_unit = сумма qty частей с trigger_tag (не 1 «за набор»).
 */
final class FormOrderCommercialRulesSetRollsTest extends TestCase
{
    public function test_набор_из_4_роллов_даёт_rolls_per_unit_4(): void
    {
        $menu = new class implements OrderBranchMenuSnapshotPort
        {
            public function listAvailableByBranch(int $branchId): array
            {
                return [
                    ['catalog_item_id' => 101, 'is_available' => true, 'price_kopecks' => 100, 'size_code' => null],
                    ['catalog_item_id' => 102, 'is_available' => true, 'price_kopecks' => 100, 'size_code' => null],
                    ['catalog_item_id' => 103, 'is_available' => true, 'price_kopecks' => 100, 'size_code' => null],
                    ['catalog_item_id' => 104, 'is_available' => true, 'price_kopecks' => 100, 'size_code' => null],
                    ['catalog_item_id' => 93, 'is_available' => true, 'price_kopecks' => 0, 'size_code' => null],
                ];
            }

            public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?array
            {
                return null;
            }

            public function findAvailableSetsByBranchAndIds(int $branchId, array $ids): array
            {
                return [
                    50 => [
                        'id' => 50,
                        'name' => 'Набор 4 ролла',
                        'is_available' => true,
                        'price_kopecks' => 120000,
                        'composition' => [
                            ['product_id' => 101, 'quantity' => 1, 'size_code' => null],
                            ['product_id' => 102, 'quantity' => 1, 'size_code' => null],
                            ['product_id' => 103, 'quantity' => 1, 'size_code' => null],
                            ['product_id' => 104, 'quantity' => 1, 'size_code' => null],
                        ],
                    ],
                ];
            }

            public function listAvailableSetsByBranch(int $branchId): array
            {
                return $this->findAvailableSetsByBranchAndIds($branchId, [50]);
            }

            public function listProductIdsByTagCode(string $tagCode): array
            {
                return $tagCode === 'complement_pool' ? [93] : [];
            }

            public function findActiveProductsByIds(array $ids): array
            {
                $out = [];
                foreach ($ids as $id) {
                    $id = (int) $id;
                    $tags = in_array($id, [101, 102, 103, 104], true) ? ['roll'] : [];
                    if ($id === 93) {
                        $tags = ['complement_pool'];
                    }
                    $out[$id] = [
                        'id' => $id,
                        'name' => 'Товар #'.$id,
                        'sku' => null,
                        'tags' => $tags,
                        'images' => [],
                        'size_grid' => [],
                    ];
                }

                return $out;
            }

            public function findProductNamesByIds(array $ids): array
            {
                $names = [];
                foreach ($ids as $id) {
                    $names[(int) $id] = 'Товар #'.(int) $id;
                }

                return $names;
            }
        };

        $rulesPort = new class implements OrderBranchCommercialRulesPort
        {
            public function findByBranch(int $branchId): ?OrderCommercialRules
            {
                return new OrderCommercialRules(
                    id: 1,
                    branchId: $branchId,
                    giftRules: [],
                    deliveryBenefit: [
                        'free_delivery_threshold_kopecks' => 0,
                        'outside_zone_surcharge_kopecks' => 0,
                        'below_threshold_fee_mode' => 'base_tariff',
                        'in_zone_at_threshold_fee_mode' => 'free',
                        'outside_zone_at_threshold_fee_mode' => 'outside_zone_surcharge_only',
                        'is_active' => false,
                    ],
                    complementSetBenefit: [
                        'is_active' => true,
                        'trigger_tag' => 'roll',
                        'units_per_set' => 2,
                        'max_sets' => 3,
                        'offer_tag' => 'complement_pool',
                    ],
                );
            }
        };

        $sut = new FormOrderCommercialRules($rulesPort, $menu);
        $factsFor = new ReflectionMethod(FormOrderCommercialRules::class, 'factsFor');
        $rules = $rulesPort->findByBranch(1);
        $this->assertNotNull($rules);

        $facts = $factsFor->invoke(
            $sut,
            1,
            $rules,
            [
                new OrderLine(
                    productId: 50,
                    name: 'Набор 4 ролла',
                    unitPriceKopecks: 120000,
                    quantity: 1,
                    lineType: OrderLineType::Set,
                ),
            ],
            null,
            [],
        );

        $this->assertSame(4, $facts->rollUnitsPerLineUnit(50));
    }

    public function test_набор_без_roll_частей_даёт_0(): void
    {
        $menu = new class implements OrderBranchMenuSnapshotPort
        {
            public function listAvailableByBranch(int $branchId): array
            {
                return [
                    ['catalog_item_id' => 200, 'is_available' => true, 'price_kopecks' => 100, 'size_code' => null],
                ];
            }

            public function findOffer(int $branchId, int $catalogItemId, ?string $sizeCode): ?array
            {
                return null;
            }

            public function findAvailableSetsByBranchAndIds(int $branchId, array $ids): array
            {
                return [
                    77 => [
                        'id' => 77,
                        'name' => 'Набор без роллов',
                        'is_available' => true,
                        'price_kopecks' => 50000,
                        'composition' => [
                            ['product_id' => 200, 'quantity' => 2, 'size_code' => null],
                        ],
                    ],
                ];
            }

            public function listAvailableSetsByBranch(int $branchId): array
            {
                return [];
            }

            public function listProductIdsByTagCode(string $tagCode): array
            {
                return [];
            }

            public function findActiveProductsByIds(array $ids): array
            {
                return [
                    200 => [
                        'id' => 200,
                        'name' => 'Суп',
                        'sku' => null,
                        'tags' => [],
                        'images' => [],
                        'size_grid' => [],
                    ],
                ];
            }

            public function findProductNamesByIds(array $ids): array
            {
                return [];
            }
        };

        $rulesPort = new class implements OrderBranchCommercialRulesPort
        {
            public function findByBranch(int $branchId): ?OrderCommercialRules
            {
                return new OrderCommercialRules(
                    id: 1,
                    branchId: $branchId,
                    giftRules: [],
                    deliveryBenefit: [
                        'free_delivery_threshold_kopecks' => 0,
                        'outside_zone_surcharge_kopecks' => 0,
                        'below_threshold_fee_mode' => 'base_tariff',
                        'in_zone_at_threshold_fee_mode' => 'free',
                        'outside_zone_at_threshold_fee_mode' => 'outside_zone_surcharge_only',
                        'is_active' => false,
                    ],
                    complementSetBenefit: [
                        'is_active' => true,
                        'trigger_tag' => 'roll',
                        'units_per_set' => 2,
                        'max_sets' => 3,
                        'offer_tag' => 'complement_pool',
                    ],
                );
            }
        };

        $sut = new FormOrderCommercialRules($rulesPort, $menu);
        $factsFor = new ReflectionMethod(FormOrderCommercialRules::class, 'factsFor');
        $rules = $rulesPort->findByBranch(1);
        $facts = $factsFor->invoke(
            $sut,
            1,
            $rules,
            [
                new OrderLine(
                    productId: 77,
                    name: 'Набор без роллов',
                    unitPriceKopecks: 50000,
                    quantity: 1,
                    lineType: OrderLineType::Set,
                ),
            ],
            null,
            [],
        );

        $this->assertSame(0, $facts->rollUnitsPerLineUnit(77));
    }
}
