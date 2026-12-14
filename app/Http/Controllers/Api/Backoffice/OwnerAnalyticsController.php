<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Order\Analytics\OwnerAnalyticsPeriod;
use App\Application\Order\Query\GetOwnerAnalyticsUseCase;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class OwnerAnalyticsController extends Controller
{
    public function summary(Request $request, GetOwnerAnalyticsUseCase $useCase): JsonResponse
    {
        $period = trim((string) $request->query('period', OwnerAnalyticsPeriod::YESTERDAY));
        if (! OwnerAnalyticsPeriod::isValid($period)) {
            return response()->json([
                'message' => 'Неизвестный срез периода. Допустимо: '.implode(', ', OwnerAnalyticsPeriod::keys()),
            ], 422);
        }

        $branchId = $this->resolveBranchId($request);

        try {
            return response()->json($useCase->execute(
                periodKey: $period,
                branchId: $branchId,
            ));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function resolveBranchId(Request $request): ?int
    {
        $raw = $request->query('branch_id');
        if ($raw === null || $raw === '') {
            return null;
        }
        $id = (int) $raw;

        return $id > 0 ? $id : null;
    }
}
