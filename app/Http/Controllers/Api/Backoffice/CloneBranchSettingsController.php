<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Company\Command\CloneBranchSettingsUseCase;
use App\Application\Company\DTO\CloneBranchSettingsDto;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class CloneBranchSettingsController extends Controller
{
    public function cloneSettings(Request $request, CloneBranchSettingsUseCase $useCase): JsonResponse
    {
        $validated = $request->validate([
            'source_branch_id' => ['required', 'integer', 'min:1'],
            'target_branch_ids' => ['required', 'array', 'min:1'],
            'target_branch_ids.*' => ['required', 'integer', 'min:1'],
            'copy_menu' => ['sometimes', 'boolean'],
            'copy_promotions' => ['sometimes', 'boolean'],
            'copy_delivery' => ['sometimes', 'boolean'],
            'mode' => ['sometimes', 'string', 'in:overwrite,skip_existing'],
        ]);

        try {
            return response()->json($useCase->execute(new CloneBranchSettingsDto(
                sourceBranchId: (int) $validated['source_branch_id'],
                targetBranchIds: array_map(static fn ($id): int => (int) $id, $validated['target_branch_ids']),
                copyMenu: (bool) ($validated['copy_menu'] ?? false),
                copyPromotions: (bool) ($validated['copy_promotions'] ?? false),
                copyDelivery: (bool) ($validated['copy_delivery'] ?? false),
                mode: (string) ($validated['mode'] ?? 'overwrite'),
            )));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
