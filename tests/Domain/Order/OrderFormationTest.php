<?php

namespace Tests\Domain\Order;

use App\Domain\Core\Order\Entity\OrderCommercialRules;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Policy\OrderFormation;
use App\Domain\Core\Order\ValueObject\OrderDeliveryAddress;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderFormationFacts;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderFormationTest extends TestCase
{
    public function test_подарок_и_все_комплекты_добавляются_по_политике(): void
    {
        $formed = OrderFormation::apply(
            baseLines: [
                $this->line(1, 'Ролл', 50000, 8, OrderLineType::Regular),
                $this->line(2, 'Сет', 30000, 1, OrderLineType::Set),
            ],
            delivery: OrderDeliveryInfo::pickup(),
            rules: $this->policy(giftMin: 10000, rollsPerSet: 4, maxSets: 3, deliveryActive: false),
            facts: new OrderFormationFacts(
                complements: [
                    ['product_id' => 10, 'name' => 'Соус'],
                    ['product_id' => 11, 'name' => 'Имбирь'],
                ],
                giftCandidates: [
                    ['product_id' => 20, 'name' => 'Подарок'],
                ],
                gift: ['product_id' => 20, 'name' => 'Подарок'],
                rollsPerUnitByLineId: [1 => 1, 2 => 0],
            ),
            channel: 'pickup',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
        );

        $types = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value.':'.$line->productId().'x'.$line->quantity(),
            $formed['lines'],
        );

        $this->assertSame([
            'regular:1x8',
            'set:2x1',
            'complement:10x2',
            'complement:11x2',
            'gift:20x1',
        ], $types);
        $this->assertSame(0, $formed['delivery']->feeKopecks());
    }

    public function test_роллы_внутри_набора_дают_комплекты(): void
    {
        // 1 сет × 3 ролла в составе + 1 отдельный ролл = 4 ролла → 1 комплект при 4/1
        $formed = OrderFormation::apply(
            baseLines: [
                $this->line(1, 'Ролл', 50000, 1, OrderLineType::Regular),
                $this->line(50, 'Набор', 120000, 1, OrderLineType::Set),
            ],
            delivery: OrderDeliveryInfo::pickup(),
            rules: $this->policy(giftMin: 99999999, rollsPerSet: 4, maxSets: 3, deliveryActive: false),
            facts: new OrderFormationFacts(
                complements: [
                    ['product_id' => 10, 'name' => 'Соус'],
                ],
                gift: null,
                rollsPerUnitByLineId: [
                    1 => 1,
                    50 => 3,
                ],
            ),
            channel: 'pickup',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
        );

        $types = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value.':'.$line->productId().'x'.$line->quantity(),
            $formed['lines'],
        );

        $this->assertSame([
            'regular:1x1',
            'set:50x1',
            'complement:10x1',
        ], $types);
    }

    public function test_набор_4_ролла_даёт_2_слота_при_rolls_per_set_2(): void
    {
        // эталон: rolls_per_set=2, max_sets=3; набор rolls_per_unit=4 → floor(4/2)=2
        $formed = OrderFormation::apply(
            baseLines: [
                $this->line(50, 'Набор 4 ролла', 120000, 1, OrderLineType::Set),
            ],
            delivery: OrderDeliveryInfo::pickup(),
            rules: $this->policy(giftMin: 99999999, rollsPerSet: 2, maxSets: 3, deliveryActive: false),
            facts: new OrderFormationFacts(
                complements: [
                    ['product_id' => 10, 'name' => 'Соус'],
                    ['product_id' => 11, 'name' => 'Васаби'],
                ],
                gift: null,
                rollsPerUnitByLineId: [
                    50 => 4,
                ],
            ),
            channel: 'pickup',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
        );

        $types = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value.':'.$line->productId().'x'.$line->quantity(),
            $formed['lines'],
        );

        $this->assertSame([
            'set:50x1',
            'complement:10x2',
            'complement:11x2',
        ], $types);
    }

    public function test_набор_qty_2_умножает_роллы(): void
    {
        // 4 ролла × qty 2 = 8 → floor(8/2)=4, cap max_sets=3 → 3 слота
        $formed = OrderFormation::apply(
            baseLines: [
                $this->line(50, 'Набор 4 ролла', 120000, 2, OrderLineType::Set),
            ],
            delivery: OrderDeliveryInfo::pickup(),
            rules: $this->policy(giftMin: 99999999, rollsPerSet: 2, maxSets: 3, deliveryActive: false),
            facts: new OrderFormationFacts(
                complements: [
                    ['product_id' => 10, 'name' => 'Соус'],
                ],
                gift: null,
                rollsPerUnitByLineId: [
                    50 => 4,
                ],
            ),
            channel: 'pickup',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
        );

        $types = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value.':'.$line->productId().'x'.$line->quantity(),
            $formed['lines'],
        );

        $this->assertSame([
            'set:50x2',
            'complement:10x3',
        ], $types);
    }

    public function test_платный_комплект_в_корзине_не_мешает_бесплатной_добавке(): void
    {
        $formed = OrderFormation::apply(
            baseLines: [
                $this->line(1, 'Ролл', 50000, 4, OrderLineType::Regular),
                $this->line(10, 'Соус', 5000, 1, OrderLineType::Regular),
            ],
            delivery: OrderDeliveryInfo::pickup(),
            rules: $this->policy(giftMin: 99999999, rollsPerSet: 4, maxSets: 1, deliveryActive: false),
            facts: new OrderFormationFacts(
                complements: [
                    ['product_id' => 10, 'name' => 'Соус'],
                ],
                gift: null,
                rollsPerUnitByLineId: [1 => 1, 10 => 0],
            ),
            channel: 'pickup',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
        );

        $types = array_map(
            static fn (OrderLine $line): string => $line->lineType()->value.':'.$line->productId().'x'.$line->quantity(),
            $formed['lines'],
        );

        $this->assertSame([
            'regular:1x4',
            'regular:10x1',
            'complement:10x1',
        ], $types);
    }

    public function test_в_зоне_ниже_порога_остаётся_базовый_тариф(): void
    {
        $formed = $this->formCourier(subtotalKopecks: 10000, threshold: 50000, remote: false, baseFee: 20000, surcharge: 5000);

        $this->assertSame(20000, $formed['delivery']->feeKopecks());
    }

    public function test_в_зоне_от_порога_доставка_бесплатная(): void
    {
        $formed = $this->formCourier(subtotalKopecks: 50000, threshold: 50000, remote: false, baseFee: 20000, surcharge: 5000);

        $this->assertSame(0, $formed['delivery']->feeKopecks());
    }

    public function test_вне_зоны_от_порога_надбавка_из_акций_больше_не_берётся(): void
    {
        $formed = $this->formCourier(subtotalKopecks: 80000, threshold: 50000, remote: true, baseFee: 20000, surcharge: 5000);

        // outside_zone_surcharge — ответственность Delivery, в Promotion всегда 0.
        $this->assertSame(0, $formed['delivery']->feeKopecks());
    }

    /**
     * @return array{lines: list<OrderLine>, delivery: OrderDeliveryInfo}
     */
    private function formCourier(
        int $subtotalKopecks,
        int $threshold,
        bool $remote,
        int $baseFee,
        int $surcharge,
    ): array {
        return OrderFormation::apply(
            baseLines: [$this->line(1, 'Ролл', $subtotalKopecks, 1, OrderLineType::Regular)],
            delivery: OrderDeliveryInfo::courier(
                OrderDeliveryAddress::create('Ленина', '1'),
                'zone-1',
                $baseFee,
            ),
            rules: $this->policy(
                giftMin: 99999999,
                rollsPerSet: 99,
                maxSets: 1,
                deliveryActive: true,
                threshold: $threshold,
                surcharge: $surcharge,
            ),
            facts: OrderFormationFacts::empty(),
            channel: 'courier',
            at: new DateTimeImmutable('2026-11-19 12:00:00'),
            timezone: 'UTC',
            zoneIsRemote: $remote,
        );
    }

    private function line(
        int $id,
        string $name,
        int $price,
        int $qty,
        OrderLineType $type,
    ): OrderLine {
        return new OrderLine($id, $name, $price, $qty, $type);
    }

    private function policy(
        int $giftMin,
        int $rollsPerSet,
        int $maxSets,
        bool $deliveryActive,
        int $threshold = 0,
        int $surcharge = 0,
    ): OrderCommercialRules {
        return new OrderCommercialRules(
            id: 1,
            branchId: 1,
            giftRules: [[
                'order_channel' => 'pickup',
                'min_order_amount_kopecks' => $giftMin,
                'benefit_type' => 'free_roll_gift',
                'offer_tag' => 'gift_pool',
                'is_active' => true,
                'allowed_weekdays' => [],
            ]],
            deliveryBenefit: [
                'free_delivery_threshold_kopecks' => $threshold,
                'outside_zone_surcharge_kopecks' => $surcharge,
                'below_threshold_fee_mode' => 'base_tariff',
                'in_zone_at_threshold_fee_mode' => 'free',
                'outside_zone_at_threshold_fee_mode' => 'outside_zone_surcharge_only',
                'is_active' => $deliveryActive,
            ],
            complementSetBenefit: [
                'trigger_tag' => 'roll',
                'units_per_set' => $rollsPerSet,
                'max_sets' => $maxSets,
                'offer_tag' => 'complement_pool',
                'is_active' => true,
            ],
        );
    }
}
