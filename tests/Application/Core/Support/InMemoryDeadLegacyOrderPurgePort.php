<?php

namespace Tests\Application\Core\Support;

use App\Application\Order\Port\DeadLegacyOrderPurgePort;
use App\Domain\Core\Order\Specification\DeadLegacyOrderSpecification;
use DateTimeImmutable;

final class InMemoryDeadLegacyOrderPurgePort implements DeadLegacyOrderPurgePort
{
    /**
     * @var array<int, array{
     *     order_id: int,
     *     status: string,
     *     created_at: DateTimeImmutable,
     *     branch_id: int|null,
     *     has_ticket: bool,
     *     has_route_stop: bool,
     *     has_payment: bool
     * }>
     */
    private array $orders = [];

    /**
     * @param  array{
     *     order_id: int,
     *     status: string,
     *     created_at: DateTimeImmutable,
     *     branch_id?: int|null,
     *     has_ticket?: bool,
     *     has_route_stop?: bool,
     *     has_payment?: bool
     * }  $order
     */
    public function seed(array $order): void
    {
        $id = (int) $order['order_id'];
        $this->orders[$id] = [
            'order_id' => $id,
            'status' => (string) $order['status'],
            'created_at' => $order['created_at'],
            'branch_id' => $order['branch_id'] ?? null,
            'has_ticket' => (bool) ($order['has_ticket'] ?? false),
            'has_route_stop' => (bool) ($order['has_route_stop'] ?? false),
            'has_payment' => (bool) ($order['has_payment'] ?? false),
        ];
    }

    public function exists(int $orderId): bool
    {
        return isset($this->orders[$orderId]);
    }

    public function listCandidates(
        DateTimeImmutable $before,
        ?array $statusWhitelist,
        ?int $branchId,
        ?int $limit,
    ): array {
        $spec = new DeadLegacyOrderSpecification($before, $statusWhitelist, $branchId);
        $matched = [];
        foreach ($this->orders as $row) {
            if ($spec->isSatisfiedBy($row)) {
                $matched[] = $row;
            }
        }

        usort($matched, static fn (array $a, array $b): int => $a['order_id'] <=> $b['order_id']);

        if ($limit !== null && $limit > 0) {
            $matched = array_slice($matched, 0, $limit);
        }

        return $matched;
    }

    public function stillMatches(
        int $orderId,
        DateTimeImmutable $before,
        ?array $statusWhitelist,
        ?int $branchId,
    ): bool {
        if (! isset($this->orders[$orderId])) {
            return false;
        }

        $spec = new DeadLegacyOrderSpecification($before, $statusWhitelist, $branchId);

        return $spec->isSatisfiedBy($this->orders[$orderId]);
    }

    public function deleteOrder(int $orderId): void
    {
        unset($this->orders[$orderId]);
    }

    /** Симуляция появления связанных данных между list и delete. */
    public function attachTicket(int $orderId): void
    {
        if (isset($this->orders[$orderId])) {
            $this->orders[$orderId]['has_ticket'] = true;
        }
    }
}
