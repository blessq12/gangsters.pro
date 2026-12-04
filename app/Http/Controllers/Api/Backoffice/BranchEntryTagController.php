<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Domain\Supporting\Menu\Enum\BranchMenuEntryKind;
use App\Domain\Supporting\Menu\Port\MenuBranchLookupPort;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Назначение глобальных тегов на product|set в рамках филиала.
 */
final class BranchEntryTagController extends Controller
{
    public function __construct(
        private readonly MenuBranchLookupPort $branches,
        private readonly BranchEntryTagRepository $entryTags,
    ) {}

    public function show(int $branchId, Request $request): JsonResponse
    {
        try {
            $this->branches->assertBranchExists($branchId);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }

        $validated = $request->validate([
            'entry_kind' => ['required', 'string', 'in:product,set'],
            'entry_id' => ['required', 'integer', 'min:1'],
        ]);

        $kind = BranchMenuEntryKind::from($validated['entry_kind']);
        $entryId = (int) $validated['entry_id'];

        return response()->json([
            'branch_id' => $branchId,
            'entry_kind' => $kind->value,
            'entry_id' => $entryId,
            'tag_ids' => $this->entryTags->findTagIdsForEntry($branchId, $kind, $entryId),
        ]);
    }

    public function sync(int $branchId, Request $request): JsonResponse
    {
        try {
            $this->branches->assertBranchExists($branchId);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }

        $validated = $request->validate([
            'entry_kind' => ['required', 'string', 'in:product,set'],
            'entry_id' => ['required', 'integer', 'min:1'],
            'tag_ids' => ['present', 'array'],
            'tag_ids.*' => ['integer', 'min:1'],
        ]);

        $kind = BranchMenuEntryKind::from($validated['entry_kind']);
        $entryId = (int) $validated['entry_id'];
        $tagIds = array_map('intval', $validated['tag_ids']);

        $this->entryTags->syncEntryTags($branchId, $kind, $entryId, $tagIds);

        return response()->json([
            'branch_id' => $branchId,
            'entry_kind' => $kind->value,
            'entry_id' => $entryId,
            'tag_ids' => $this->entryTags->findTagIdsForEntry($branchId, $kind, $entryId),
        ]);
    }
}
