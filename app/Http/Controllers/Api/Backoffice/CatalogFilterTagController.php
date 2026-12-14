<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Catalog\Command\DeleteFilterTagUseCase;
use App\Application\Catalog\Command\ReorderFilterTagsUseCase;
use App\Application\Catalog\Command\ReplaceProductFilterTagsUseCase;
use App\Application\Catalog\Command\SaveFilterTagUseCase;
use App\Application\Catalog\Query\ListFilterTagsUseCase;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class CatalogFilterTagController extends Controller
{
    public function index(ListFilterTagsUseCase $useCase): JsonResponse
    {
        return response()->json($useCase->execute());
    }

    public function store(Request $request, SaveFilterTagUseCase $useCase): JsonResponse
    {
        return $this->save($request, $useCase, null);
    }

    public function update(int $id, Request $request, SaveFilterTagUseCase $useCase): JsonResponse
    {
        return $this->save($request, $useCase, $id);
    }

    public function destroy(int $id, DeleteFilterTagUseCase $useCase): JsonResponse
    {
        try {
            $useCase->execute($id);

            return response()->json(['ok' => true]);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }
    }

    public function reorder(Request $request, ReorderFilterTagsUseCase $useCase): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);

        try {
            return response()->json($useCase->execute(array_map(
                static fn ($id): int => (int) $id,
                $validated['ids'],
            )));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function replaceProductTags(
        int $id,
        Request $request,
        ReplaceProductFilterTagsUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'filter_tag_ids' => ['required', 'array'],
            'filter_tag_ids.*' => ['integer', 'min:1'],
        ]);

        try {
            return response()->json($useCase->execute(
                $id,
                array_map(static fn ($tagId): int => (int) $tagId, $validated['filter_tag_ids']),
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private function save(Request $request, SaveFilterTagUseCase $useCase, ?int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        try {
            return response()->json($useCase->execute(
                id: $id,
                name: (string) $validated['name'],
                sortOrder: (int) ($validated['sort_order'] ?? 0),
                isActive: (bool) ($validated['is_active'] ?? true),
            ), $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
