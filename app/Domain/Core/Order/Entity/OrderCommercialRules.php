<?php

namespace App\Domain\Core\Order\Entity;

use App\Domain\Core\Order\Enum\OrderProductTag;
use Carbon\Carbon;

/**
 * Коммерческие правила оформления заказа филиала (1:1 с branch).
 * Подарок/комплект-каталог и надбавка вне зоны — не здесь (меню филиала / Delivery).
 */
final class OrderCommercialRules
{
    /**
     * @param  list<array{
     *     order_channel: string,
     *     min_order_amount_kopecks: int,
     *     benefit_type: string,
     *     is_active: bool,
     *     allowed_weekdays: list<int>,
     *     offer_tag?: string
     * }>  $giftRules
     * @param  array{
     *     free_delivery_threshold_kopecks: int,
     *     outside_zone_surcharge_kopecks: int,
     *     below_threshold_fee_mode: string,
     *     in_zone_at_threshold_fee_mode: string,
     *     outside_zone_at_threshold_fee_mode: string,
     *     is_active: bool
     * }  $deliveryBenefit
     * @param  array{
     *     is_active: bool,
     *     trigger_tag?: string,
     *     units_per_set?: int,
     *     rolls_per_set?: int,
     *     max_sets: int,
     *     offer_tag?: string
     * }  $complementSetBenefit  rolls_per_set — legacy alias units_per_set
     */
    public function __construct(
        private readonly int $id,
        private readonly int $branchId,
        private readonly array $giftRules,
        private readonly array $deliveryBenefit,
        private readonly array $complementSetBenefit,
    ) {}

    public function id(): int
    {
        return $this->id;
    }

    public function branchId(): int
    {
        return $this->branchId;
    }

    /**
     * @return list<array{
     *     order_channel: string,
     *     min_order_amount_kopecks: int,
     *     benefit_type: string,
     *     is_active: bool,
     *     allowed_weekdays: list<int>
     * }>
     */
    public function giftRules(): array
    {
        return $this->giftRules;
    }

    /**
     * @return array{
     *     free_delivery_threshold_kopecks: int,
     *     outside_zone_surcharge_kopecks: int,
     *     below_threshold_fee_mode: string,
     *     in_zone_at_threshold_fee_mode: string,
     *     outside_zone_at_threshold_fee_mode: string,
     *     is_active: bool
     * }
     */
    public function deliveryBenefit(): array
    {
        return $this->deliveryBenefit;
    }

    /**
     * @return array{
     *     is_active: bool,
     *     trigger_tag?: string,
     *     units_per_set?: int,
     *     rolls_per_set?: int,
     *     max_sets: int,
     *     offer_tag?: string
     * }
     */
    public function complementSetBenefit(): array
    {
        return $this->complementSetBenefit;
    }

    /**
     * Сколько единиц trigger_tag нужно на один комплект.
     */
    public function complementUnitsPerSet(): int
    {
        $benefit = $this->complementSetBenefit;

        return max(1, (int) ($benefit['units_per_set'] ?? $benefit['rolls_per_set'] ?? 1));
    }

    public function complementTriggerTag(): string
    {
        $tag = trim((string) ($this->complementSetBenefit['trigger_tag'] ?? ''));

        return $tag !== '' ? $tag : OrderProductTag::Roll->value;
    }

    public function complementOfferTag(): string
    {
        $tag = trim((string) ($this->complementSetBenefit['offer_tag'] ?? ''));

        return $tag !== '' ? $tag : OrderProductTag::ComplementPool->value;
    }

    /**
     * Теги пулов подарка по всем правилам (без дублей).
     *
     * @return list<string>
     */
    public function giftOfferTags(): array
    {
        $tags = [];
        foreach ($this->giftRules as $rule) {
            $tag = trim((string) ($rule['offer_tag'] ?? ''));
            $tag = $tag !== '' ? $tag : OrderProductTag::GiftPool->value;
            $tags[$tag] = $tag;
        }

        return $tags === [] ? [OrderProductTag::GiftPool->value] : array_values($tags);
    }

    /**
     * @return array{
     *     order_channel: string,
     *     min_order_amount_kopecks: int,
     *     benefit_type: string,
     *     is_active: bool,
     *     allowed_weekdays: list<int>
     * }|null
     */
    public function giftRuleForChannel(string $channel): ?array
    {
        foreach ($this->giftRules as $rule) {
            if (($rule['order_channel'] ?? null) === $channel) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Пустой allowed_weekdays = без ограничения по дням.
     * Дни: ISO-8601 (1 = пн … 7 = вс).
     *
     * @param  array{
     *     order_channel?: string,
     *     min_order_amount_kopecks?: int,
     *     benefit_type?: string,
     *     is_active?: bool,
     *     allowed_weekdays?: list<int>
     * }  $rule
     */
    public function isGiftRuleAllowedOnDate(array $rule, \DateTimeInterface $at, string $timezone): bool
    {
        if (! ($rule['is_active'] ?? false)) {
            return false;
        }

        $days = $rule['allowed_weekdays'] ?? [];
        if (! is_array($days) || $days === []) {
            return true;
        }

        $normalized = [];
        foreach ($days as $day) {
            $int = (int) $day;
            if ($int >= 1 && $int <= 7) {
                $normalized[$int] = $int;
            }
        }

        if ($normalized === []) {
            return true;
        }

        $isoWeekday = Carbon::parse($at)->timezone($timezone)->isoWeekday();

        return isset($normalized[$isoWeekday]);
    }
}
