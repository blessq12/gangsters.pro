<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Catalog\Command\SaveCatalogCategoryUseCase;
use App\Application\Catalog\Command\SaveCatalogSetUseCase;
use App\Application\Catalog\Command\SaveCatalogTagUseCase;
use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Catalog\SystemTagCodes;
use App\Domain\Supporting\Menu\Repository\BranchEntryTagRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Справочник сети: Category / Tag / Set без branch.
 */
final class CatalogReferenceController extends Controller
{
    public function __construct(
        private readonly CatalogReferencePresenter $presenter,
    ) {}

    public function indexCategories(CategoryRepository $categories): JsonResponse
    {
        return response()->json([
            'items' => array_map(
                fn (Category $row): array => $this->presenter->category($row),
                $categories->listAll(),
            ),
        ]);
    }

    public function storeCategory(Request $request, SaveCatalogCategoryUseCase $useCase): JsonResponse
    {
        return $this->saveCategory($request, $useCase, null);
    }

    public function updateCategory(int $id, Request $request, SaveCatalogCategoryUseCase $useCase): JsonResponse
    {
        return $this->saveCategory($request, $useCase, $id);
    }

    public function destroyCategory(int $id, CategoryRepository $categories): JsonResponse
    {
        $categories->delete($id);

        return response()->json(['ok' => true]);
    }

    public function indexTags(TagRepository $tags): JsonResponse
    {
        return response()->json([
            'items' => array_map(
                fn (Tag $row): array => $this->presenter->tag($row),
                $tags->listAll(),
            ),
        ]);
    }

    public function storeTag(Request $request, SaveCatalogTagUseCase $useCase): JsonResponse
    {
        return $this->saveTag($request, $useCase, null);
    }

    public function updateTag(int $id, Request $request, SaveCatalogTagUseCase $useCase): JsonResponse
    {
        return $this->saveTag($request, $useCase, $id);
    }

    public function destroyTag(
        int $id,
        TagRepository $tags,
        BranchEntryTagRepository $entryTags,
    ): JsonResponse {
        $tag = $tags->findById($id);
        if ($tag !== null && SystemTagCodes::isSystem($tag->code())) {
            return response()->json(['message' => 'Системный тег нельзя удалить.'], 422);
        }

        $entryTags->deleteByTagId($id);
        $tags->delete($id);

        return response()->json(['ok' => true]);
    }

    public function indexSets(SetRepository $sets): JsonResponse
    {
        return response()->json([
            'items' => array_map(
                fn (Set $row): array => $this->presenter->set($row),
                $sets->listAll(),
            ),
        ]);
    }

    public function showSet(int $id, SetRepository $sets): JsonResponse
    {
        $set = $sets->findById($id);
        if ($set === null) {
            return response()->json(['message' => 'Набор не найден.'], 404);
        }

        return response()->json($this->presenter->set($set));
    }

    public function storeSet(Request $request, SaveCatalogSetUseCase $useCase): JsonResponse
    {
        return $this->saveSet($request, $useCase, null);
    }

    public function updateSet(int $id, Request $request, SaveCatalogSetUseCase $useCase): JsonResponse
    {
        return $this->saveSet($request, $useCase, $id);
    }

    public function destroySet(int $id, SetRepository $sets): JsonResponse
    {
        $sets->delete($id);

        return response()->json(['ok' => true]);
    }

    private function saveCategory(Request $request, SaveCatalogCategoryUseCase $useCase, ?int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['required', 'boolean'],
        ]);

        try {
            return response()->json($useCase->execute(
                id: $id,
                name: (string) $validated['name'],
                slug: isset($validated['slug']) ? (string) $validated['slug'] : null,
                sortOrder: (int) $validated['sort_order'],
                isActive: (bool) $validated['is_active'],
            ), $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private function saveTag(Request $request, SaveCatalogTagUseCase $useCase, ?int $id): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'label' => ['required', 'string', 'max:255'],
            'color' => ['required', 'string', 'max:32'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ]);

        try {
            return response()->json($useCase->execute(
                id: $id,
                code: (string) $validated['code'],
                label: (string) $validated['label'],
                color: (string) $validated['color'],
                isActive: (bool) $validated['is_active'],
                sortOrder: (int) $validated['sort_order'],
            ), $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private function saveSet(Request $request, SaveCatalogSetUseCase $useCase, ?int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'string', 'in:active,archived'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.catalog_item_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        try {
            return response()->json($useCase->execute(
                id: $id,
                name: (string) $validated['name'],
                slug: isset($validated['slug']) ? (string) $validated['slug'] : null,
                description: isset($validated['description']) ? (string) $validated['description'] : null,
                status: (string) $validated['status'],
                lines: array_map(
                    static fn (array $line): array => [
                        'catalog_item_id' => (int) $line['catalog_item_id'],
                        'quantity' => (int) $line['quantity'],
                    ],
                    $validated['lines'],
                ),
            ), $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
