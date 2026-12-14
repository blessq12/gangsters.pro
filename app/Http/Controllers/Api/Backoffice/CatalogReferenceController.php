<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Catalog\Command\AddCatalogSetImageUseCase;
use App\Application\Catalog\Command\DeleteCatalogSetImageUseCase;
use App\Application\Catalog\Command\DeleteSetPriceUseCase;
use App\Application\Catalog\Command\ReorderCategoriesUseCase;
use App\Application\Catalog\Command\ReplaceCategoryEntriesUseCase;
use App\Application\Catalog\Command\SaveCatalogCategoryUseCase;
use App\Application\Catalog\Command\SaveCatalogSetUseCase;
use App\Application\Catalog\Command\SaveSetPriceUseCase;
use App\Application\Catalog\Command\UpdateCatalogSetImageUseCase;
use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Application\Catalog\Query\ListSetsWithPricesUseCase;
use App\Application\Catalog\Query\ListVitrineCategoriesUseCase;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\SetImageRepository;
use App\Domain\Supporting\Catalog\Repository\SetPriceRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Справочник + витрина каталога: Category / Set / prices / entries.
 */
final class CatalogReferenceController extends Controller
{
    public function __construct(
        private readonly CatalogReferencePresenter $presenter,
    ) {}

    public function indexCategories(ListVitrineCategoriesUseCase $useCase): JsonResponse
    {
        return response()->json($useCase->execute());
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

    public function reorderCategories(Request $request, ReorderCategoriesUseCase $useCase): JsonResponse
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

    public function replaceCategoryItems(
        int $id,
        Request $request,
        ReplaceCategoryEntriesUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.entry_kind' => ['required', 'string', 'in:product,set'],
            'items.*.entry_id' => ['required', 'integer', 'min:1'],
            'items.*.sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        try {
            return response()->json($useCase->execute($id, $validated['items']));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function indexSets(ListSetsWithPricesUseCase $useCase): JsonResponse
    {
        return response()->json($useCase->execute());
    }

    public function showSet(
        int $id,
        SetRepository $sets,
        SetImageRepository $images,
        SetPriceRepository $prices,
        CatalogPresenter $catalogPresenter,
    ): JsonResponse {
        $set = $sets->findById($id);
        if ($set === null) {
            return response()->json(['message' => 'Набор не найден.'], 404);
        }
        $row = $this->presenter->set($set);
        $row['images'] = array_map(
            fn (array $image): array => $catalogPresenter->adminImage($image),
            $images->listBySetId($set->id()),
        );
        $price = $prices->find($set->id());
        $row['is_available'] = $price?->isAvailable() ?? false;
        $row['price_kopecks'] = $price?->priceKopecks() ?? 0;
        $row['has_price'] = $price !== null;

        return response()->json($row);
    }

    public function storeSetImage(
        Request $request,
        int $id,
        AddCatalogSetImageUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'file' => ['required', 'file', 'image', 'max:10240'],
            'focus_x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'focus_y' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $focusX = array_key_exists('focus_x', $validated) ? (float) $validated['focus_x'] : null;
        $focusY = array_key_exists('focus_y', $validated) ? (float) $validated['focus_y'] : null;
        if (($focusX === null) xor ($focusY === null)) {
            return response()->json(['message' => 'focus_x и focus_y задаются только парой.'], 422);
        }

        try {
            return response()->json($useCase->execute($id, $validated['file'], $focusX, $focusY), 201);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function updateSetImage(
        Request $request,
        int $id,
        int $imageId,
        UpdateCatalogSetImageUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'focus_x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'focus_y' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $focusX = array_key_exists('focus_x', $validated) ? (float) $validated['focus_x'] : null;
        $focusY = array_key_exists('focus_y', $validated) ? (float) $validated['focus_y'] : null;
        if (($focusX === null) xor ($focusY === null)) {
            return response()->json(['message' => 'focus_x и focus_y задаются только парой.'], 422);
        }

        try {
            return response()->json($useCase->execute(
                setId: $id,
                imageId: $imageId,
                focusX: $focusX,
                focusY: $focusY,
                sortOrder: isset($validated['sort_order']) ? (int) $validated['sort_order'] : null,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function destroySetImage(
        int $id,
        int $imageId,
        DeleteCatalogSetImageUseCase $useCase,
    ): JsonResponse {
        try {
            return response()->json($useCase->execute($id, $imageId));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function storeSet(Request $request, SaveCatalogSetUseCase $useCase): JsonResponse
    {
        return $this->saveSet($request, $useCase, null);
    }

    public function updateSet(int $id, Request $request, SaveCatalogSetUseCase $useCase): JsonResponse
    {
        return $this->saveSet($request, $useCase, $id);
    }

    public function destroySet(int $id, DeleteSetPriceUseCase $useCase, SetRepository $sets): JsonResponse
    {
        try {
            $useCase->execute($id);
            $sets->delete($id);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }

        return response()->json(['ok' => true]);
    }

    public function upsertSetPrice(int $id, Request $request, SaveSetPriceUseCase $useCase): JsonResponse
    {
        $validated = $request->validate([
            'is_available' => ['required', 'boolean'],
            'price_kopecks' => ['required', 'integer', 'min:0'],
        ]);

        try {
            return response()->json($useCase->execute(
                setId: $id,
                isAvailable: (bool) $validated['is_available'],
                priceKopecks: (int) $validated['price_kopecks'],
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private function saveCategory(Request $request, SaveCatalogCategoryUseCase $useCase, ?int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'is_on_vitrine' => ['sometimes', 'boolean'],
        ]);

        try {
            return response()->json($useCase->execute(
                id: $id,
                name: (string) $validated['name'],
                slug: isset($validated['slug']) ? (string) $validated['slug'] : null,
                sortOrder: (int) $validated['sort_order'],
                isActive: (bool) $validated['is_active'],
                isOnVitrine: (bool) ($validated['is_on_vitrine'] ?? false),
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
            'is_on_vitrine' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.catalog_item_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'lines.*.size_code' => ['sometimes', 'nullable', 'string', 'max:64'],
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
                        'size_code' => $line['size_code'] ?? null,
                    ],
                    $validated['lines'],
                ),
                isOnVitrine: (bool) ($validated['is_on_vitrine'] ?? false),
            ), $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}