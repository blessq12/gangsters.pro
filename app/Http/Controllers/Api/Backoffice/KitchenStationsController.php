<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Production\Kitchen\Command\ClaimStationUseCase;
use App\Application\Production\Kitchen\Command\MarkWorkUnitCookedUseCase;
use App\Application\Production\Kitchen\Command\MarkWorkUnitPackedUseCase;
use App\Application\Production\Kitchen\Command\ReleaseStationUseCase;
use App\Application\Production\Kitchen\DTO\ClaimStationDto;
use App\Application\Production\Kitchen\DTO\MarkWorkUnitCookedDto;
use App\Application\Production\Kitchen\DTO\MarkWorkUnitPackedDto;
use App\Application\Production\Kitchen\DTO\ReleaseStationDto;
use App\Application\Production\Kitchen\Query\ListActiveKitchenOrdersUseCase;
use App\Application\Production\Kitchen\Query\ListKitchenStationBoardUseCase;
use App\Domain\Core\Production\Enum\StationCategory;
use App\Http\Controllers\Controller;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * HTTP API кухни to-be (станции/единицы). Тонкий слой над UC 08.
 * Mode off → 404 feature-disabled. parallel|instead → UC 08.
 */
final class KitchenStationsController extends Controller
{
    public function __construct(
        private readonly KitchenToBeFlag $flag,
    ) {}

    public function claim(Request $request, ClaimStationUseCase $useCase): JsonResponse
    {
        if ($disabled = $this->disabled()) {
            return $disabled;
        }

        $payload = $this->body($request);
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $stationId = (int) ($payload['station_id'] ?? 0);
        $categoryRaw = (string) ($payload['category'] ?? '');
        $accountNumber = trim((string) ($payload['account_number'] ?? ''));

        $category = StationCategory::tryFrom($categoryRaw);
        if ($branchId < 1 || $stationId < 1 || $category === null || $accountNumber === '') {
            return new JsonResponse(['message' => 'Некорректные параметры claim.'], 422);
        }

        try {
            $result = $useCase->execute(new ClaimStationDto(
                branchId: $branchId,
                stationId: $stationId,
                category: $category,
                accountNumber: $accountNumber,
            ));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 422);
        }

        return new JsonResponse($result);
    }

    public function release(Request $request, ReleaseStationUseCase $useCase): JsonResponse
    {
        if ($disabled = $this->disabled()) {
            return $disabled;
        }

        $payload = $this->body($request);
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $stationId = (int) ($payload['station_id'] ?? 0);
        if ($branchId < 1 || $stationId < 1) {
            return new JsonResponse(['message' => 'Некорректные параметры release.'], 422);
        }

        try {
            $result = $useCase->execute(new ReleaseStationDto(
                branchId: $branchId,
                stationId: $stationId,
            ));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 422);
        }

        return new JsonResponse($result);
    }

    public function board(
        Request $request,
        int $stationId,
        ListKitchenStationBoardUseCase $useCase,
    ): JsonResponse {
        if ($disabled = $this->disabled()) {
            return $disabled;
        }

        return $this->boardResponse($request, $stationId, $useCase);
    }

    public function queue(Request $request, ListKitchenStationBoardUseCase $useCase): JsonResponse
    {
        if ($disabled = $this->disabled()) {
            return $disabled;
        }

        $payload = $this->queryAndBody($request);
        $stationId = (int) ($payload['station_id'] ?? 0);
        if ($stationId < 1) {
            return new JsonResponse(['message' => 'station_id обязателен.'], 422);
        }

        return $this->boardResponse($request, $stationId, $useCase);
    }

    public function markCooked(
        Request $request,
        int $orderId,
        string $unitId,
        MarkWorkUnitCookedUseCase $useCase,
    ): JsonResponse {
        if ($disabled = $this->disabled()) {
            return $disabled;
        }

        $payload = $this->body($request);
        $stationId = (int) ($payload['station_id'] ?? 0);
        if ($stationId < 1) {
            return new JsonResponse(['message' => 'station_id обязателен.'], 422);
        }

        try {
            $result = $useCase->execute(new MarkWorkUnitCookedDto(
                orderId: $orderId,
                unitId: $unitId,
                stationId: $stationId,
            ));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 422);
        }

        return new JsonResponse($result);
    }

    public function markPacked(
        Request $request,
        int $orderId,
        string $unitId,
        MarkWorkUnitPackedUseCase $useCase,
    ): JsonResponse {
        if ($disabled = $this->disabled()) {
            return $disabled;
        }

        $payload = $this->body($request);
        $stationId = (int) ($payload['station_id'] ?? 0);
        if ($stationId < 1) {
            return new JsonResponse(['message' => 'station_id обязателен.'], 422);
        }

        try {
            $result = $useCase->execute(new MarkWorkUnitPackedDto(
                orderId: $orderId,
                unitId: $unitId,
                cutterStationId: $stationId,
            ));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 422);
        }

        return new JsonResponse($result);
    }

    public function orders(Request $request, ListActiveKitchenOrdersUseCase $useCase): JsonResponse
    {
        if ($disabled = $this->disabled()) {
            return $disabled;
        }

        $payload = $this->queryAndBody($request);
        $branchId = (int) ($payload['branch_id'] ?? 0);
        if ($branchId < 1) {
            return new JsonResponse(['message' => 'branch_id обязателен.'], 422);
        }

        try {
            $result = $useCase->execute($branchId);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 422);
        }

        return new JsonResponse($result);
    }

    private function boardResponse(
        Request $request,
        int $stationId,
        ListKitchenStationBoardUseCase $useCase,
    ): JsonResponse {
        $payload = $this->queryAndBody($request);
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $categoryRaw = $payload['category'] ?? null;
        $category = is_string($categoryRaw) && $categoryRaw !== ''
            ? StationCategory::tryFrom($categoryRaw)
            : null;

        if ($branchId < 1 || $stationId < 1) {
            return new JsonResponse(['message' => 'branch_id и station_id обязательны.'], 422);
        }

        if ($categoryRaw !== null && $categoryRaw !== '' && $category === null) {
            return new JsonResponse(['message' => 'Некорректная category.'], 422);
        }

        try {
            $result = $useCase->execute($branchId, $stationId, $category);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 422);
        }

        return new JsonResponse($result);
    }

    private function disabled(): ?JsonResponse
    {
        if ($this->flag->runsTobeFlow()) {
            return null;
        }

        return new JsonResponse([
            'message' => 'Kitchen to-be disabled.',
            'code' => 'kitchen_tobe_disabled',
            'mode' => $this->flag->mode()->value,
        ], 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        $json = $request->json()->all();
        if (is_array($json) && $json !== []) {
            return $json;
        }

        return $request->request->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function queryAndBody(Request $request): array
    {
        return array_merge($request->query->all(), $this->body($request));
    }
}
