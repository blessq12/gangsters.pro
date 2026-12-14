<?php

namespace App\Infrastructure\Delivery\Mapper;

use App\Domain\Core\Delivery\Routing\Entity\RouteSheet;
use App\Domain\Core\Delivery\Routing\Entity\RouteStop;
use App\Domain\Core\Delivery\Routing\Enum\RouteStopOutcome;
use App\Infrastructure\Delivery\Model\RouteSheetModel;
use App\Infrastructure\Delivery\Model\RouteStopModel;
use App\Shared\ValueObject\PhaseMarks;

final class RouteSheetMapper
{
    public function toDomain(RouteSheetModel $row): RouteSheet
    {
        $stops = [];
        $stopRows = $row->relationLoaded('stops')
            ? $row->stops
            : $row->stops()->get();

        foreach ($stopRows as $stop) {
            if (! $stop instanceof RouteStopModel) {
                continue;
            }

            $stops[] = new RouteStop(
                orderId: (int) $stop->order_id,
                position: (int) $stop->position,
                outcome: RouteStopOutcome::from((string) $stop->status),
                reason: (string) ($stop->settlement_note ?? ''),
                phaseMarks: PhaseMarks::fromArray(is_array($stop->phase_marks) ? $stop->phase_marks : null),
            );
        }

        return RouteSheet::restore(
            (int) $row->id,
            (int) ($row->branch_id ?? 0),
            (string) $row->status,
            $stops,
            $row->courier_id !== null ? (int) $row->courier_id : null,
            is_array($row->phase_marks) ? $row->phase_marks : null,
        );
    }

    /**
     * @return array{sheet: array<string, mixed>, stops: list<array<string, mixed>>}
     */
    public function toPersistence(RouteSheet $sheet): array
    {
        $stops = [];
        foreach ($sheet->stops() as $stop) {
            $marks = $stop->phaseMarks()->toArray();
            $stops[] = [
                'order_id' => $stop->orderId(),
                'position' => $stop->position(),
                'status' => $stop->outcome()->value,
                'settlement_note' => $stop->reason() !== '' ? $stop->reason() : null,
                'phase_marks' => $marks !== [] ? $marks : null,
            ];
        }

        $sheetMarks = $sheet->phaseMarks()->toArray();

        return [
            'sheet' => [
                'branch_id' => $sheet->branchId(),
                'status' => $sheet->status()->value,
                'courier_id' => $sheet->courierId(),
                'phase_marks' => $sheetMarks !== [] ? $sheetMarks : null,
            ],
            'stops' => $stops,
        ];
    }
}
