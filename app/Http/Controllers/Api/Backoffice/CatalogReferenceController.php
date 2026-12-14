<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Catalog\Command\AddCatalogSetImageUseCase;
use App\Application\Catalog\Command\DeleteCatalogSetImageUseCase;
use App\Application\Catalog\Command\DeleteSetPriceUseCase;
use App\Application\Catalog\Command\ReorderCategoriesUseCase;
use App\Application\Catalog\Command\ReplaceCategoryEntriesUseCase;
use App\Application\Catalog\Command\SaveCatalogCategoryUseCase;
use App\Application\Catalog\Command\SaveCatalogSetUseCase;
use App\Application\Catalog\Command\SaveCatalogTagUseCase;
use App\Application\Catalog\Command\SaveSetPriceUseCase;
use App\Application\Catalog\Command\UpdateCatalogSetImageUseCase;
use App\Application\Catalog\Presenter\CatalogPresenter;
use App\Application\Catalog\Presenter\CatalogReferencePresenter;
use App\Application\Catalog\Query\ListSetsWithPricesUseCase;
use App\Application\Catalog\Query\ListVitrineCategoriesUseCase;
use App\Domain\Supporting\Catalog\Repository\SetImageRepository;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Enum\CatalogEntryKind;
use App\Domain\Supporting\Catalog\Repository\CategoryRepository;
use App\Domain\Supporting\Catalog\Repository\EntryTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\Repository\TagRepository;
use App\Domain\Supporting\Catalog\SystemTagCodes;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Справочник + витрина каталога: Category / Tag / Set / prices / entries / entry-tags.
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
        EntryTagRepository $entryTags,
    ): JsonResponse {
        $tag = $tags->findById($id);
        if ($tag !== null && SystemTagCodes::isSystem($tag->code())) {
            return response()->json(['message' => 'Системный тег нельзя удалить.'], 422);
        }

        $entryTags->deleteByTagId($id);
        $tags->delete($id);

        return response()->json(['ok' => true]);
    }

    public function indexSets(ListSetsWithPricesUseCase $useCase): JsonResponse
    {
        return response()->json($useCase->execute());
    }

    public function showSet(
        int $id,
        SetRepository $sets,
        EntryTagRepository $entryTags,
        SetImageRepository $images,
        CatalogPresenter $catalogPresenter,
    ): JsonResponse {
        $set = $sets->findById($id);
        if ($set === null) {
            return response()->json(['message' => 'Набор не найден.'], 404);
        }
        $row = $this->presenter->set($set);
        $row['tag_ids'] = $entryTags->findTagIdsForEntry(CatalogEntryKind::Set, $set->id());
        $row['images'] = array_map(
            fn (array $image): array => $catalogPresenter->adminImage($image),
            $images->listBySetId($set->id()),
        );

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

    public function showEntryTags(Request $request, EntryTagRepository $entryTags): JsonResponse
    {
        $validated = $request->validate([
            'entry_kind' => ['required', 'string', 'in:product,set'],
            'entry_id' => ['required', 'integer', 'min:1'],
        ]);
        $kind = CatalogEntryKind::from((string) $validated['entry_kind']);

        return response()->json([
            'entry_kind' => $kind->value,
            'entry_id' => (int) $validated['entry_id'],
            'tag_ids' => $entryTags->findTagIdsForEntry($kind, (int) $validated['entry_id']),
        ]);
    }

    public function syncEntryTags(Request $request, EntryTagRepository $entryTags): JsonResponse
    {
        $validated = $request->validate([
            'entry_kind' => ['required', 'string', 'in:product,set'],
            'entry_id' => ['required', 'integer', 'min:1'],
            'tag_ids' => ['required', 'array'],
            'tag_ids.*' => ['integer', 'min:1'],
        ]);
        $kind = CatalogEntryKind::from((string) $validated['entry_kind']);
        $entryId = (int) $validated['entry_id'];
        $tagIds = array_map(static fn ($id): int => (int) $id, $validated['tag_ids']);
        $entryTags->syncEntryTags($kind, $entryId, $tagIds);

        return response()->json([
            'entry_kind' => $kind->value,
            'entry_id' => $entryId,
            'tag_ids' => $entryTags->findTagIdsForEntry($kind, $entryId),
        ]);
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
            ), $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
