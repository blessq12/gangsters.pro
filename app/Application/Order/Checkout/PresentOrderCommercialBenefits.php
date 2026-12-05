<?php

namespace App\Application\Order\Checkout;

use App\Domain\Core\Order\Entity\OrderCommercialRules;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\ValueObject\OrderFormationFacts;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Shared\Enum\DeliveryMethod;
use DateTimeInterface;

/**
 * Презентация коммерческих выгод из уже применённого formation (без повторного policy).
 */
final class PresentOrderCommercialBenefits
{
    /**
     * @param  list<OrderLine>  $lines
     * @return array<string, mixed>
     */
    public function present(
        OrderCommercialRules $rules,
        OrderFormationFacts $facts,
        array $lines,
        string $channel,
        DateTimeInterface $at,
        int $itemsTotalKopecks,
        int $deliveryFeeKopecks,
    ): array {
        $giftRule = $rules->giftRuleForChannel($channel) ?? [];
        $weekdayOk = $giftRule !== [] && $rules->isGiftRuleAllowedOnDate(
            $giftRule,
            $at,
            (string) config('app.timezone', 'UTC'),
        );
        $giftThreshold = (int) ($giftRule['min_order_amount_kopecks'] ?? 0);
        $thresholdMet = $itemsTotalKopecks >= $giftThreshold;
        $giftCandidatesRaw = $facts->giftCandidates();
        $giftRuleOk = $weekdayOk && $thresholdMet && $giftCandidatesRaw !== [];

        $giftCandidates = [];
        if ($giftRuleOk) {
            foreach ($giftCandidatesRaw as $candidate) {
                $productId = (int) ($candidate['product_id'] ?? 0);
                if ($productId < 1) {
                    continue;
                }
                $giftCandidates[] = [
                    'id' => $productId,
                    'product_id' => $productId,
                    'name' => (string) ($candidate['name'] ?? ''),
                ];
            }
        }

        $giftLine = null;
        $rollCount = 0;
        foreach ($lines as $line) {
            if ($line->lineType() === OrderLineType::Gift && $giftLine === null) {
                $giftLine = $line;
            }
            if ($line->isBillable()) {
                $rollCount += $facts->rollUnitsPerLineUnit($line->productId()) * $line->quantity();
            }
        }

        $complement = $rules->complementSetBenefit();
        $deliveryBenefit = $rules->deliveryBenefit();
        $threshold = (int) ($deliveryBenefit['free_delivery_threshold_kopecks'] ?? 0);
        $rollsPerSet = $rules->complementUnitsPerSet();
        $maxSets = (int) ($complement['max_sets'] ?? 0);
        $entitled = (int) ($complement['is_active'] ?? false)
            ? min(intdiv($rollCount, $rollsPerSet), $maxSets)
            : 0;

        $complementOffers = [];
        if ((bool) ($complement['is_active'] ?? false)) {
            foreach ($facts->complements() as $row) {
                $productId = (int) ($row['product_id'] ?? 0);
                if ($productId < 1) {
                    continue;
                }
                $complementOffers[] = [
                    'id' => $productId,
                    'product_id' => $productId,
                    'name' => (string) ($row['name'] ?? ''),
                ];
            }
        }

        return [
            'gift_active' => (bool) ($giftRule['is_active'] ?? false),
            'gift_weekday_ok' => $weekdayOk,
            'gift_allowed_weekdays' => $giftRule['allowed_weekdays'] ?? [],
            'gift_eligible' => $giftRuleOk,
            'gift_selected' => $giftLine !== null,
            'gift_threshold_kopecks' => $giftThreshold,
            'gift_current_kopecks' => $itemsTotalKopecks,
            'gift_remaining_kopecks' => max(0, $giftThreshold - $itemsTotalKopecks),
            'gift_candidates' => $giftCandidates,
            'rolls_per_set' => $rollsPerSet,
            'complement_max_sets' => $maxSets,
            'roll_count' => $rollCount,
            'complement_entitled' => $entitled,
            'remaining_roll_count' => max(0, ($entitled + 1) * $rollsPerSet - $rollCount),
            'complement_active' => (bool) ($complement['is_active'] ?? false),
            'complements' => $complementOffers,
            'delivery_active' => (bool) ($deliveryBenefit['is_active'] ?? false),
            'delivery_reached' => $channel === DeliveryMethod::Courier->value
                && (bool) ($deliveryBenefit['is_active'] ?? false)
                && $itemsTotalKopecks >= $threshold
                && $deliveryFeeKopecks === 0,
            'free_delivery_threshold_kopecks' => $threshold,
            'remaining_to_free_kopecks' => max(0, $threshold - $itemsTotalKopecks),
        ];
    }
}
