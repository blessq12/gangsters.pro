<?php

namespace App\Domain\Core\Order\Policy;

use App\Domain\Core\Order\Entity\OrderCommercialRules;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderFormationFacts;
use App\Domain\Core\Order\ValueObject\OrderLine;
use DateTimeInterface;

/**
 * Применяет коммерческие правила к позициям и тарифу доставки при оформлении/пересчёте.
 *
 * @phpstan-type FormationResult array{
 *     lines: list<OrderLine>,
 *     delivery: OrderDeliveryInfo
 * }
 */
final class OrderFormation
{
    /**
     * @param  list<OrderLine>  $baseLines  только regular|set
     * @return FormationResult
     */
    public static function apply(
        array $baseLines,
        OrderDeliveryInfo $delivery,
        OrderCommercialRules $rules,
        OrderFormationFacts $facts,
        string $channel,
        DateTimeInterface $at,
        string $timezone,
        bool $zoneIsRemote = false,
    ): array {
        self::assertBaseLines($baseLines);

        $lines = self::stampHotOnBaseLines(array_values($baseLines), $facts);
        $lines = [...$lines, ...self::complementLines($lines, $rules, $facts)];
        $lines = [...$lines, ...self::giftLines($lines, $rules, $facts, $channel, $at, $timezone)];
        $delivery = self::applyDeliveryBenefit($lines, $delivery, $rules, $zoneIsRemote);

        return [
            'lines' => $lines,
            'delivery' => $delivery,
        ];
    }

    /**
     * @param  list<OrderLine>  $baseLines
     * @return list<OrderLine>
     */
    private static function stampHotOnBaseLines(array $baseLines, OrderFormationFacts $facts): array
    {
        $stamped = [];
        foreach ($baseLines as $line) {
            $isHot = $line->isHot() || $facts->isHot($line->productId());
            if ($isHot === $line->isHot()) {
                $stamped[] = $line;

                continue;
            }
            $stamped[] = new OrderLine(
                productId: $line->productId(),
                name: $line->name(),
                unitPriceKopecks: $line->unitPriceKopecks(),
                quantity: $line->quantity(),
                lineType: $line->lineType(),
                isHot: $isHot,
                sizeCode: $line->sizeCode(),
                sizeLabel: $line->sizeLabel(),
            );
        }

        return $stamped;
    }

    /**
     * @param  list<OrderLine>  $baseLines
     */
    private static function assertBaseLines(array $baseLines): void
    {
        if ($baseLines === []) {
            throw new \InvalidArgumentException('Заказ нельзя создать с пустой корзиной.');
        }

        foreach ($baseLines as $line) {
            if (! $line instanceof OrderLine) {
                throw new \InvalidArgumentException('Ожидался OrderLine.');
            }
            if (! in_array($line->lineType(), [OrderLineType::Regular, OrderLineType::Set], true)) {
                throw new \InvalidArgumentException(
                    'Базовые позиции заказа могут быть только regular или set.',
                );
            }
        }
    }

    /**
     * @param  list<OrderLine>  $lines
     * @return list<OrderLine>
     */
    private static function complementLines(
        array $lines,
        OrderCommercialRules $rules,
        OrderFormationFacts $facts,
    ): array {
        $benefit = $rules->complementSetBenefit();
        if (! ($benefit['is_active'] ?? false)) {
            return [];
        }

        $rollsPerSet = $rules->complementUnitsPerSet();
        $maxSets = max(0, (int) ($benefit['max_sets'] ?? 0));
        if ($maxSets < 1) {
            return [];
        }

        $rollCount = 0;
        foreach ($lines as $line) {
            if (! $line->isBillable()) {
                continue;
            }
            $rollCount += $facts->rollUnitsPerLineUnit($line->productId()) * $line->quantity();
        }

        $sets = min($maxSets, intdiv($rollCount, $rollsPerSet));
        if ($sets < 1) {
            return [];
        }

        $complements = $facts->complements();
        if ($complements === []) {
            return [];
        }

        // Независимо per-SKU: каждый комплектный до entitled, без общего бюджета.
        $result = [];
        foreach ($complements as $complement) {
            $productId = (int) $complement['product_id'];
            $quantity = $facts->complementQuantity($productId, $sets);
            if ($quantity < 1) {
                continue;
            }
            $result[] = new OrderLine(
                productId: $productId,
                name: (string) $complement['name'],
                unitPriceKopecks: 0,
                quantity: $quantity,
                lineType: OrderLineType::Complement,
                isHot: (bool) ($complement['is_hot'] ?? false),
            );
        }

        return $result;
    }

    /**
     * @param  list<OrderLine>  $lines
     * @return list<OrderLine>
     */
    private static function giftLines(
        array $lines,
        OrderCommercialRules $rules,
        OrderFormationFacts $facts,
        string $channel,
        DateTimeInterface $at,
        string $timezone,
    ): array {
        $rule = $rules->giftRuleForChannel($channel);
        if ($rule === null || ! $rules->isGiftRuleAllowedOnDate($rule, $at, $timezone)) {
            return [];
        }

        $minAmount = (int) ($rule['min_order_amount_kopecks'] ?? 0);
        if (self::billableSubtotal($lines) < $minAmount) {
            return [];
        }

        $gift = $facts->gift();
        if ($gift === null) {
            return [];
        }

        return [
            new OrderLine(
                productId: (int) $gift['product_id'],
                name: (string) $gift['name'],
                unitPriceKopecks: 0,
                quantity: 1,
                lineType: OrderLineType::Gift,
                isHot: (bool) ($gift['is_hot'] ?? false),
            ),
        ];
    }

    /**
     * @param  list<OrderLine>  $lines
     */
    private static function applyDeliveryBenefit(
        array $lines,
        OrderDeliveryInfo $delivery,
        OrderCommercialRules $rules,
        bool $zoneIsRemote,
    ): OrderDeliveryInfo {
        if (! $delivery->isCourier()) {
            return $delivery->withFee(0);
        }

        $benefit = $rules->deliveryBenefit();
        if (! ($benefit['is_active'] ?? false)) {
            return $delivery;
        }

        $threshold = (int) ($benefit['free_delivery_threshold_kopecks'] ?? 0);
        $atThreshold = self::billableSubtotal($lines) >= $threshold;
        $mode = ! $atThreshold
            ? (string) ($benefit['below_threshold_fee_mode'] ?? 'base_tariff')
            : ($zoneIsRemote
                ? (string) ($benefit['outside_zone_at_threshold_fee_mode'] ?? 'outside_zone_surcharge_only')
                : (string) ($benefit['in_zone_at_threshold_fee_mode'] ?? 'free'));

        // Надбавка вне зоны — ответственность Delivery, не Promotion Policy.
        return $delivery->withFee(self::feeByMode(
            $mode,
            $delivery->feeKopecks(),
            0,
        ));
    }

    private static function feeByMode(string $mode, int $baseFeeKopecks, int $surchargeKopecks): int
    {
        return match ($mode) {
            'base_tariff' => $baseFeeKopecks,
            'free' => 0,
            'outside_zone_surcharge_only' => $surchargeKopecks,
            'base_plus_surcharge' => $baseFeeKopecks + $surchargeKopecks,
            default => throw new \InvalidArgumentException('Неизвестный режим тарифа доставки: '.$mode),
        };
    }

    /**
     * @param  list<OrderLine>  $lines
     */
    private static function billableSubtotal(array $lines): int
    {
        $total = 0;
        foreach ($lines as $line) {
            if ($line->isBillable()) {
                $total += $line->lineTotalKopecks();
            }
        }

        return $total;
    }
}
