<?php

namespace App\Infrastructure\Branch\Mapper;

use App\Domain\Core\Order\Entity\OrderCommercialRules;
use App\Domain\Core\Order\Enum\OrderProductTag;
use App\Infrastructure\Branch\Model\BranchCommercialRulesModel;

final class OrderCommercialRulesMapper
{
    /** @var list<int> */
    private const DEFAULT_COURIER_WEEKDAYS = [1, 2, 3, 4];

    public function toDomain(BranchCommercialRulesModel $row): OrderCommercialRules
    {
        $giftRules = is_array($row->gift_rules) ? $row->gift_rules : [];
        $deliveryBenefit = is_array($row->delivery_benefit) ? $row->delivery_benefit : [];
        $complementSetBenefit = is_array($row->complement_set_benefit) ? $row->complement_set_benefit : [];

        return new OrderCommercialRules(
            id: (int) $row->id,
            branchId: (int) $row->branch_id,
            giftRules: $this->normalizeGiftRules($giftRules),
            deliveryBenefit: $deliveryBenefit,
            complementSetBenefit: $this->normalizeComplementSetBenefit($complementSetBenefit),
        );
    }

    /**
     * Единственное место, где legacy rolls_per_set читается как units_per_set.
     *
     * @param  array<string, mixed>  $raw
     * @return array{is_active: bool, trigger_tag: string, units_per_set: int, max_sets: int, offer_tag: string}
     */
    private function normalizeComplementSetBenefit(array $raw): array
    {
        $triggerTag = trim((string) ($raw['trigger_tag'] ?? ''));
        $offerTag = trim((string) ($raw['offer_tag'] ?? ''));

        return [
            'is_active' => (bool) ($raw['is_active'] ?? false),
            'trigger_tag' => $triggerTag !== '' ? $triggerTag : OrderProductTag::Roll->value,
            'units_per_set' => max(1, (int) ($raw['units_per_set'] ?? $raw['rolls_per_set'] ?? 1)),
            'max_sets' => max(0, (int) ($raw['max_sets'] ?? 0)),
            'offer_tag' => $offerTag !== '' ? $offerTag : OrderProductTag::ComplementPool->value,
        ];
    }

    /**
     * @param  array<mixed>  $rules
     * @return list<array<string, mixed>>
     */
    private function normalizeGiftRules(array $rules): array
    {
        $normalized = [];
        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $offerTag = trim((string) ($rule['offer_tag'] ?? ''));
            $rule['offer_tag'] = $offerTag !== '' ? $offerTag : OrderProductTag::GiftPool->value;
            $normalized[] = $rule;
        }

        return $normalized;
    }

    /**
     * @param  array{
     *     gift_pickup_min_order_kopecks: int,
     *     gift_courier_min_order_kopecks: int,
     *     gift_courier_weekdays: list<int>,
     *     gift_benefit_active: bool,
     *     delivery_free_threshold_kopecks: int,
     *     delivery_outside_zone_surcharge_kopecks: int,
     *     delivery_benefit_active: bool,
     *     complement_set_benefit_active: bool,
     *     complement_set_rolls_per_set: int,
     *     complement_set_max_sets: int
     * }  $fields
     * @return array{gift_rules: list<array<string, mixed>>, delivery_benefit: array<string, mixed>, complement_set_benefit: array<string, mixed>}
     */
    public function flatFieldsToPersistence(array $fields): array
    {
        $giftActive = (bool) $fields['gift_benefit_active'];

        return [
            'gift_rules' => [
                [
                    'order_channel' => 'pickup',
                    'min_order_amount_kopecks' => $this->requiredPositiveInt(
                        $fields['gift_pickup_min_order_kopecks'],
                        'gift_pickup_min_order_kopecks',
                    ),
                    'benefit_type' => 'free_roll_gift',
                    'is_active' => $giftActive,
                    'allowed_weekdays' => [],
                    'offer_tag' => OrderProductTag::GiftPool->value,
                ],
                [
                    'order_channel' => 'courier',
                    'min_order_amount_kopecks' => $this->requiredPositiveInt(
                        $fields['gift_courier_min_order_kopecks'],
                        'gift_courier_min_order_kopecks',
                    ),
                    'benefit_type' => 'free_roll_gift',
                    'is_active' => $giftActive,
                    'allowed_weekdays' => $this->normalizeWeekdays(
                        $fields['gift_courier_weekdays'],
                        self::DEFAULT_COURIER_WEEKDAYS,
                    ),
                    'offer_tag' => OrderProductTag::GiftPool->value,
                ],
            ],
            'delivery_benefit' => [
                'free_delivery_threshold_kopecks' => $this->requiredNonNegativeInt(
                    $fields['delivery_free_threshold_kopecks'],
                    'delivery_free_threshold_kopecks',
                ),
                'outside_zone_surcharge_kopecks' => $this->requiredNonNegativeInt(
                    $fields['delivery_outside_zone_surcharge_kopecks'],
                    'delivery_outside_zone_surcharge_kopecks',
                ),
                'below_threshold_fee_mode' => 'base_tariff',
                'in_zone_at_threshold_fee_mode' => 'free',
                'outside_zone_at_threshold_fee_mode' => 'outside_zone_surcharge_only',
                'is_active' => (bool) $fields['delivery_benefit_active'],
            ],
            'complement_set_benefit' => [
                'is_active' => (bool) $fields['complement_set_benefit_active'],
                'trigger_tag' => OrderProductTag::Roll->value,
                'units_per_set' => $this->requiredPositiveInt(
                    $fields['complement_set_rolls_per_set'],
                    'complement_set_rolls_per_set',
                ),
                'max_sets' => $this->requiredPositiveInt(
                    $fields['complement_set_max_sets'],
                    'complement_set_max_sets',
                ),
                'offer_tag' => OrderProductTag::ComplementPool->value,
            ],
        ];
    }

    /**
     * @param  list<int>  $fallback
     * @return list<int>
     */
    private function normalizeWeekdays(mixed $raw, array $fallback): array
    {
        if (! is_array($raw) || $raw === []) {
            return $fallback;
        }

        $days = [];
        foreach ($raw as $day) {
            $int = (int) $day;
            if ($int >= 1 && $int <= 7) {
                $days[$int] = $int;
            }
        }

        if ($days === []) {
            return $fallback;
        }

        $list = array_values($days);
        sort($list);

        return $list;
    }

    private function requiredPositiveInt(mixed $value, string $field): int
    {
        if ($value === null || $value === '') {
            throw new \InvalidArgumentException("Поле {$field} обязательно для коммерческих правил.");
        }

        $int = (int) $value;
        if ($int <= 0) {
            throw new \InvalidArgumentException("Поле {$field} должно быть положительным.");
        }

        return $int;
    }

    private function requiredNonNegativeInt(mixed $value, string $field): int
    {
        if ($value === null || $value === '') {
            throw new \InvalidArgumentException("Поле {$field} обязательно для коммерческих правил.");
        }

        $int = (int) $value;
        if ($int < 0) {
            throw new \InvalidArgumentException("Поле {$field} не может быть отрицательным.");
        }

        return $int;
    }
}
