<?php

namespace Tests\Application\Core\Support;

use App\Domain\Core\Delivery\Routing\Entity\RouteSheet;
use App\Domain\Core\Delivery\Routing\Enum\RouteSheetStatus;
use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;
use App\Domain\Core\Delivery\Routing\Repository\RouteSheetRepository;

final class InMemoryRouteSheetRepository implements RouteSheetRepository
{
    /** @var array<int, RouteSheet> */
    private array $sheets = [];

    private int $nextId = 1;

    public function findById(int $id): ?RouteSheet
    {
        return $this->sheets[$id] ?? null;
    }

    public function findOpenByOrderId(int $orderId): ?RouteSheet
    {
        foreach ($this->sheets as $sheet) {
            if (! in_array($sheet->status(), [RouteSheetStatus::Released, RouteSheetStatus::InDelivery], true)) {
                continue;
            }

            foreach ($sheet->stops() as $stop) {
                if ($stop->orderId() === $orderId && $stop->outcome() === RouteStopOutcome::Pending) {
                    return $sheet;
                }
            }
        }

        return null;
    }

    public function listActivePageByBranch(int $branchId, int $offset, int $limit): array
    {
        return array_slice($this->listVisibleByBranch($branchId), $offset, $limit);
    }

    public function countActiveByBranch(int $branchId): int
    {
        return count($this->listVisibleByBranch($branchId));
    }

    public function countOpen(?int $branchId = null): int
    {
        if ($branchId === null || $branchId < 1) {
            return count($this->listOpenSheets());
        }

        return count(array_values(array_filter(
            $this->listOpenSheets(),
            static fn (RouteSheet $sheet): bool => $sheet->branchId() === $branchId,
        )));
    }

    /**
     * @return list<RouteSheet>
     */
    private function listOpenSheets(): array
    {
        return array_values(array_filter(
            $this->sheets,
            static fn (RouteSheet $sheet): bool => in_array(
                $sheet->status(),
                [RouteSheetStatus::Released, RouteSheetStatus::InDelivery],
                true,
            ),
        ));
    }

    /**
     * @return list<RouteSheet>
     */
    private function listVisibleByBranch(int $branchId): array
    {
        return array_values(array_filter(
            array_values($this->sheets),
            static fn (RouteSheet $sheet): bool => $sheet->branchId() === $branchId
                && in_array(
                    $sheet->status(),
                    [RouteSheetStatus::Released, RouteSheetStatus::InDelivery, RouteSheetStatus::Completed],
                    true,
                ),
        ));
    }

    public function listVisibleToCourierPage(
        int $courierId,
        int $offset,
        int $limit,
        ?string $status = null,
    ): array {
        return array_slice($this->visibleToCourier($courierId, $status), $offset, $limit);
    }

    public function countVisibleToCourier(int $courierId, ?string $status = null): int
    {
        return count($this->visibleToCourier($courierId, $status));
    }

    /**
     * @return list<RouteSheet>
     */
    private function visibleToCourier(int $courierId, ?string $status = null): array
    {
        $allowed = $status !== null && $status !== ''
            ? [RouteSheetStatus::from($status)]
            : [RouteSheetStatus::Released, RouteSheetStatus::InDelivery, RouteSheetStatus::Completed];

        return array_values(array_filter(
            array_values($this->sheets),
            static function (RouteSheet $sheet) use ($courierId, $allowed): bool {
                if ($sheet->courierId() !== $courierId) {
                    return false;
                }

                return in_array($sheet->status(), $allowed, true);
            },
        ));
    }

    public function save(RouteSheet $sheet): void
    {
        if (! $sheet->hasId()) {
            $sheet->assignId($this->nextId++);
        }

        $this->sheets[$sheet->id()] = $sheet;
    }
}
