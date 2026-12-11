<?php

namespace App\Application\Delivery\Presenter;

use App\Application\Order\Sla\SlaPresenter;
use App\Domain\Core\Delivery\Routing\Entity\RouteSheet;
use App\Domain\Core\Delivery\Routing\Entity\RouteStop;
use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;
use App\Domain\Core\Delivery\Routing\Port\DeliveryOrderStopSnapshotPort;
use DateTimeImmutable;

final class RouteSheetPresenter
{
    public function __construct(
        private readonly DeliveryOrderStopSnapshotPort $orderStops,
        private readonly SlaPresenter $slaPresenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(RouteSheet $sheet, bool $hideCancelled = false): array
    {
        $orderIds = [];
        foreach ($sheet->stops() as $stop) {
            $orderIds[] = $stop->orderId();
        }
        $snapshots = $this->orderStops->findMany($orderIds);

        $stops = [];
        foreach ($sheet->stops() as $stop) {
            if ($hideCancelled && $stop->outcome() === RouteStopOutcome::Cancelled) {
                continue;
            }
            $stops[] = $this->presentStop(
                $stop,
                $snapshots[$stop->orderId()] ?? null,
            );
        }

        return [
            'id' => $sheet->hasId() ? $sheet->id() : null,
            'branch_id' => $sheet->branchId(),
            'status' => $sheet->status()->value,
            'courier_id' => $sheet->courierId(),
            'stops' => $stops,
        ];
    }

    /**
     * @param  list<RouteSheet>  $sheets
     * @return list<array<string, mixed>>
     */
    public function presentList(array $sheets, bool $hideCancelled = false): array
    {
        $result = [];
        foreach ($sheets as $sheet) {
            $result[] = $this->present($sheet, $hideCancelled);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $order
     * @return array<string, mixed>
     */
    private function presentStop(RouteStop $stop, ?array $order): array
    {
        if ($order !== null) {
            $order = [
                ...$order,
                'sla' => $this->slaPresenter->forOrderContext(
                    status: (string) ($order['status'] ?? ''),
                    scheduledAt: $this->parseOptionalTimestamp($order['scheduled_at'] ?? null),
                    releasedAt: $this->parseOptionalTimestamp($order['released_at'] ?? null),
                ),
            ];
        }

        return [
            'order_id' => $stop->orderId(),
            'position' => $stop->position(),
            'outcome' => $stop->outcome()->value,
            'reason' => $stop->reason() !== '' ? $stop->reason() : null,
            'order' => $order,
        ];
    }

    private function parseOptionalTimestamp(mixed $raw): ?DateTimeImmutable
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return new DateTimeImmutable($raw);
    }
}
