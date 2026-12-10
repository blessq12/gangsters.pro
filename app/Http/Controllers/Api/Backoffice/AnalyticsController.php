<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Analytics\Query\GetSlaSummaryUseCase;
use App\Http\Controllers\Controller;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AnalyticsController extends Controller
{
    public function slaSummary(Request $request, GetSlaSummaryUseCase $useCase): JsonResponse
    {
        [$from, $to] = $this->parsePeriod($request);

        return response()->json($useCase->execute($from, $to));
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function parsePeriod(Request $request): array
    {
        $fromRaw = trim((string) $request->query('from', ''));
        $toRaw = trim((string) $request->query('to', ''));

        $from = $fromRaw !== ''
            ? new DateTimeImmutable($fromRaw.' 00:00:00')
            : new DateTimeImmutable('today 00:00:00');
        $to = $toRaw !== ''
            ? new DateTimeImmutable($toRaw.' 23:59:59')
            : new DateTimeImmutable('today 23:59:59');

        if ($from > $to) {
            return [$to, $from];
        }

        return [$from, $to];
    }
}
