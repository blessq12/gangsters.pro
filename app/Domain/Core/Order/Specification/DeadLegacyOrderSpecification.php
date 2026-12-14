<?php

namespace App\Domain\Core\Order\Specification;

use App\Domain\Core\Order\Enum\OrderStatus;
use DateTimeImmutable;

/**
 * GoF Specification: dead legacy = не hard-waiting (preorder/confirmed_preorder)
 * + пустые соседние BC + cutoff. Статус `new` при пустых BC и before — кандидат.
 */
final class DeadLegacyOrderSpecification
{
    /**
     * @param  list<string>|null  $statusWhitelist  сужение кандидатов (значения enum)
     */
    public function __construct(
        private readonly DateTimeImmutable $before,
        private readonly ?array $statusWhitelist = null,
        private readonly ?int $branchId = null,
    ) {}

    /**
     * Hard-guard waiting без тикета: только preorder / confirmed_preorder.
     * `new` сюда не входит — старые без PRD/DLV/PAY идут в purge.
     *
     * @return list<string>
     */
    public static function orderOnlyWaitingValues(): array
    {
        return [
            OrderStatus::Preorder->value,
            OrderStatus::ConfirmedPreorder->value,
        ];
    }

    public static function isOrderOnlyWaiting(string $status): bool
    {
        return in_array($status, self::orderOnlyWaitingValues(), true);
    }

    /**
     * @param  array{
     *     order_id: int,
     *     status: string,
     *     created_at: DateTimeImmutable,
     *     branch_id: int|null,
     *     has_ticket: bool,
     *     has_route_stop: bool,
     *     has_payment: bool
     * }  $candidate
     */
    public function isSatisfiedBy(array $candidate): bool
    {
        $status = (string) $candidate['status'];

        if (self::isOrderOnlyWaiting($status)) {
            return false;
        }

        if ($this->statusWhitelist !== null && $this->statusWhitelist !== []) {
            if (! in_array($status, $this->statusWhitelist, true)) {
                return false;
            }
        }

        if ($this->branchId !== null) {
            $branchId = $candidate['branch_id'] ?? null;
            if ($branchId === null || (int) $branchId !== $this->branchId) {
                return false;
            }
        }

        if ($candidate['created_at'] >= $this->before) {
            return false;
        }

        if ($candidate['has_ticket'] || $candidate['has_route_stop'] || $candidate['has_payment']) {
            return false;
        }

        return true;
    }
}
