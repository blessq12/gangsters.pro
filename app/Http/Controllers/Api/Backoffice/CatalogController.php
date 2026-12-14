<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Application\Catalog\Command\AddCatalogItemImageUseCase;
use App\Application\Catalog\Command\DeleteCatalogItemImageUseCase;
use App\Application\Catalog\Command\DeleteItemPriceUseCase;
use App\Application\Catalog\Command\DeleteProductUseCase;
use App\Application\Catalog\Command\ReplaceProductRelationsUseCase;
use App\Application\Catalog\Command\SaveItemPriceUseCase;
use App\Application\Catalog\Command\SaveProductUseCase;
use App\Application\Catalog\Command\UpdateCatalogItemImageUseCase;
use App\Application\Catalog\Command\UpdateProductActiveUseCase;
use App\Application\Catalog\Command\UpdateProductFlagsUseCase;
use App\Application\Catalog\DTO\SaveProductDto;
use App\Application\Catalog\DTO\UpdateProductActiveDto;
use App\Application\Catalog\Query\GetAdminCatalogUseCase;
use App\Application\Catalog\Query\GetAdminItemPricesUseCase;
use App\Application\Catalog\Query\GetAdminProductUseCase;
use App\Application\Catalog\Query\ListAdminProductsUseCase;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class CatalogController extends Controller
{
    public function show(GetAdminCatalogUseCase $useCase): JsonResponse
    {
        return response()->json($useCase->execute());
    }

    public function listProducts(Request $request, ListAdminProductsUseCase $useCase): JsonResponse
    {
        $q = $request->query('q');

        return response()->json($useCase->execute(
            offset: (int) $request->query('offset', 0),
            limit: (int) $request->query('limit', 20),
            q: is_string($q) ? $q : null,
        ));
    }

    public function showProduct(int $id, GetAdminProductUseCase $useCase): JsonResponse
    {
        try {
            return response()->json($useCase->execute($id));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }
    }

    public function storeProduct(Request $request, SaveProductUseCase $useCase): JsonResponse
    {
        return $this->saveProduct($request, $useCase, null);
    }

    public function updateProduct(Request $request, int $id, SaveProductUseCase $useCase): JsonResponse
    {
        return $this->saveProduct($request, $useCase, $id);
    }

    public function updateProductActive(Request $request, int $id, UpdateProductActiveUseCase $useCase): JsonResponse
    {
        $payload = $request->json()->all();
        if (! is_array($payload)) {
            return response()->json(['message' => 'Ожидается JSON-объект.'], 422);
        }

        if (! array_key_exists('is_active', $payload)) {
            return response()->json(['message' => 'Поле is_active обязательно.'], 422);
        }

        try {
            return response()->json($useCase->execute(new UpdateProductActiveDto(
                productId: $id,
                isActive: (bool) $payload['is_active'],
            )));
        } catch (InvalidArgumentException $exception) {
            $status = $exception->getMessage() === 'Товар не найден.' ? 404 : 422;

            return response()->json(['message' => $exception->getMessage()], $status);
        }
    }

    public function destroyProduct(int $id, DeleteProductUseCase $useCase): JsonResponse
    {
        try {
            return response()->json($useCase->execute($id));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function updateProductFlags(
        Request $request,
        int $id,
        UpdateProductFlagsUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'is_roll' => ['required', 'boolean'],
            'is_hot' => ['required', 'boolean'],
            'is_complement' => ['required', 'boolean'],
            'is_gift' => ['required', 'boolean'],
            'is_accompanying' => ['required', 'boolean'],
            'is_on_vitrine' => ['required', 'boolean'],
        ]);

        try {
            return response()->json($useCase->execute(
                productId: $id,
                isRoll: (bool) $validated['is_roll'],
                isHot: (bool) $validated['is_hot'],
                isComplement: (bool) $validated['is_complement'],
                isGift: (bool) $validated['is_gift'],
                isAccompanying: (bool) $validated['is_accompanying'],
                isOnVitrine: (bool) $validated['is_on_vitrine'],
            ));
        } catch (InvalidArgumentException $exception) {
            $status = $exception->getMessage() === 'Товар не найден.' ? 404 : 422;

            return response()->json(['message' => $exception->getMessage()], $status);
        }
    }

    public function replaceProductRelations(
        Request $request,
        int $id,
        ReplaceProductRelationsUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'related_product_ids' => ['required', 'array'],
            'related_product_ids.*' => ['integer', 'min:1'],
        ]);

        try {
            return response()->json($useCase->execute(
                productId: $id,
                relatedIds: array_map(static fn ($rid): int => (int) $rid, $validated['related_product_ids']),
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function indexItemPrices(GetAdminItemPricesUseCase $useCase): JsonResponse
    {
        return response()->json($useCase->execute());
    }

    public function upsertItemPrice(
        Request $request,
        int $id,
        SaveItemPriceUseCase $useCase,
    ): JsonResponse {
        $validated = $request->validate([
            'is_available' => ['required', 'boolean'],
            'price_kopecks' => ['required', 'integer', 'min:0'],
            'size_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        try {
            return response()->json($useCase->execute(
                productId: $id,
                isAvailable: (bool) $validated['is_available'],
                priceKopecks: (int) $validated['price_kopecks'],
                sizeCode: isset($validated['size_code']) ? (string) $validated['size_code'] : null,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function destroyItemPrice(
        int $id,
        Request $request,
        DeleteItemPriceUseCase $useCase,
    ): JsonResponse {
        $sizeCode = $request->query('size_code');
        $useCase->execute(
            productId: $id,
            sizeCode: is_string($sizeCode) ? $sizeCode : null,
        );

        return response()->json(['ok' => true]);
    }

    public function storeItemImage(
        Request $request,
        int $id,
        AddCatalogItemImageUseCase $useCase,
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
            $result = $useCase->execute($id, $validated['file'], $focusX, $focusY);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result, 201);
    }

    public function updateItemImage(
        Request $request,
        int $id,
        int $imageId,
        UpdateCatalogItemImageUseCase $useCase,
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
                $id,
                $imageId,
                $focusX,
                $focusY,
                isset($validated['sort_order']) ? (int) $validated['sort_order'] : null,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function destroyItemImage(
        int $id,
        int $imageId,
        DeleteCatalogItemImageUseCase $useCase,
    ): JsonResponse {
        try {
            return response()->json($useCase->execute($id, $imageId));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private function saveProduct(Request $request, SaveProductUseCase $useCase, ?int $id): JsonResponse
    {
        $request->validate([
            'payload' => ['required', 'string'],
            'images' => ['nullable', 'array'],
            'images.*' => ['file', 'image', 'max:10240'],
            'images_meta' => ['nullable', 'string'],
            'existing_images' => ['nullable', 'string'],
            'deleted_image_ids' => ['nullable', 'string'],
        ]);

        try {
            $payload = $this->decodeJsonObject($request->input('payload'), 'payload');
            $imagesMeta = $this->decodeJsonList($request->input('images_meta', '[]'), 'images_meta');
            $existingImages = $this->decodeJsonList($request->input('existing_images', '[]'), 'existing_images');
            $deletedImageIds = $this->decodeJsonList($request->input('deleted_image_ids', '[]'), 'deleted_image_ids');
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $name = trim((string) ($payload['name'] ?? ''));
        $status = (string) ($payload['status'] ?? '');
        if ($name === '' || $status === '') {
            return response()->json(['message' => 'payload: нужны name и status.'], 422);
        }

        $files = $request->file('images', []);
        if (! is_array($files)) {
            $files = $files !== null ? [$files] : [];
        }
        $files = array_values(array_filter($files));

        $newImages = [];
        foreach ($files as $index => $file) {
            $meta = is_array($imagesMeta[$index] ?? null) ? $imagesMeta[$index] : [];
            $focusX = array_key_exists('focus_x', $meta) ? (float) $meta['focus_x'] : 50.0;
            $focusY = array_key_exists('focus_y', $meta) ? (float) $meta['focus_y'] : 50.0;
            $newImages[] = [
                'file' => $file,
                'focus_x' => $focusX,
                'focus_y' => $focusY,
                'sort_order' => array_key_exists('sort_order', $meta) && $meta['sort_order'] !== null
                    ? (int) $meta['sort_order']
                    : $index,
            ];
        }

        $existingNormalized = [];
        foreach ($existingImages as $index => $row) {
            if (! is_array($row) || ! isset($row['id'])) {
                continue;
            }
            $existingNormalized[] = [
                'id' => (int) $row['id'],
                'focus_x' => array_key_exists('focus_x', $row) ? (float) $row['focus_x'] : null,
                'focus_y' => array_key_exists('focus_y', $row) ? (float) $row['focus_y'] : null,
                'sort_order' => array_key_exists('sort_order', $row)
                    ? (int) $row['sort_order']
                    : $index,
            ];
        }

        $deletedNormalized = [];
        foreach ($deletedImageIds as $imageId) {
            if (is_numeric($imageId) && (int) $imageId > 0) {
                $deletedNormalized[] = (int) $imageId;
            }
        }

        $ingredients = [];
        if (isset($payload['ingredients']) && is_array($payload['ingredients'])) {
            $ingredients = array_values(array_map('strval', $payload['ingredients']));
        }

        $nutrition = null;
        if (isset($payload['nutrition']) && is_array($payload['nutrition'])) {
            $nutrition = $payload['nutrition'];
        }

        $techCardLines = [];
        $rawTechCard = $payload['tech_card'] ?? null;
        $rawLines = is_array($rawTechCard) && isset($rawTechCard['lines']) && is_array($rawTechCard['lines'])
            ? $rawTechCard['lines']
            : [];
        foreach ($rawLines as $row) {
            if (! is_array($row)) {
                continue;
            }
            $ref = trim((string) ($row['ingredient_ref'] ?? ''));
            $unit = trim((string) ($row['unit'] ?? ''));
            $qty = isset($row['quantity']) ? (float) $row['quantity'] : 0.0;
            if ($ref === '' || $unit === '' || $qty <= 0) {
                continue;
            }
            $techCardLines[] = [
                'ingredient_ref' => $ref,
                'quantity' => $qty,
                'unit' => $unit,
            ];
        }

        $sizeGrid = [];
        if (isset($payload['size_grid']) && is_array($payload['size_grid'])) {
            foreach ($payload['size_grid'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $code = trim((string) ($row['code'] ?? ''));
                $label = trim((string) ($row['label'] ?? ''));
                $unit = trim((string) ($row['unit'] ?? ''));
                if ($code === '' || $label === '' || $unit === '') {
                    continue;
                }
                $sizeGrid[] = [
                    'code' => $code,
                    'label' => $label,
                    'unit' => $unit,
                    'amount' => array_key_exists('amount', $row) && $row['amount'] !== null && $row['amount'] !== ''
                        ? (float) $row['amount']
                        : null,
                    'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : count($sizeGrid),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                ];
            }
        }

        $techCards = [];
        if (isset($payload['tech_cards']) && is_array($payload['tech_cards'])) {
            foreach ($payload['tech_cards'] as $card) {
                if (! is_array($card)) {
                    continue;
                }
                $cardLines = [];
                $rawCardLines = is_array($card['lines'] ?? null) ? $card['lines'] : [];
                foreach ($rawCardLines as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $ref = trim((string) ($row['ingredient_ref'] ?? ''));
                    $unit = trim((string) ($row['unit'] ?? ''));
                    $qty = isset($row['quantity']) ? (float) $row['quantity'] : 0.0;
                    if ($ref === '' || $unit === '' || $qty <= 0) {
                        continue;
                    }
                    $cardLines[] = [
                        'ingredient_ref' => $ref,
                        'quantity' => $qty,
                        'unit' => $unit,
                    ];
                }
                $sizeCode = isset($card['size_code']) ? trim((string) $card['size_code']) : '';
                $techCards[] = [
                    'size_code' => $sizeCode !== '' ? $sizeCode : null,
                    'lines' => $cardLines,
                ];
            }
        }

        try {
            $result = $useCase->execute(new SaveProductDto(
                id: $id,
                name: $name,
                weight: isset($payload['weight']) && $payload['weight'] !== null && $payload['weight'] !== ''
                    ? (int) $payload['weight']
                    : null,
                status: $status,
                description: isset($payload['description']) ? (string) $payload['description'] : null,
                sku: isset($payload['sku']) ? (string) $payload['sku'] : null,
                ingredients: $ingredients,
                nutrition: $nutrition,
                newImages: $newImages,
                existingImages: $existingNormalized,
                deletedImageIds: $deletedNormalized,
                techCardLines: $techCardLines,
                sizeGrid: $sizeGrid,
                techCards: $techCards,
                isRoll: $this->payloadBool($payload, 'is_roll'),
                isHot: $this->payloadBool($payload, 'is_hot'),
                isComplement: $this->payloadBool($payload, 'is_complement'),
                isGift: $this->payloadBool($payload, 'is_gift'),
                isAccompanying: $this->payloadBool($payload, 'is_accompanying'),
                isOnVitrine: $this->payloadBool($payload, 'is_on_vitrine'),
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result, $id === null ? 201 : 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonObject(mixed $raw, string $field): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            throw new InvalidArgumentException($field.': ожидается JSON-объект.');
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException($field.': ожидается JSON-объект.');
        }

        return $decoded;
    }

    /**
     * @return list<mixed>
     */
    private function decodeJsonList(mixed $raw, string $field): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (! is_string($raw)) {
            throw new InvalidArgumentException($field.': ожидается JSON-массив.');
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new InvalidArgumentException($field.': ожидается JSON-массив.');
        }

        return array_values($decoded);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function payloadBool(array $payload, string $key): bool
    {
        if (! array_key_exists($key, $payload)) {
            return false;
        }

        return filter_var($payload[$key], FILTER_VALIDATE_BOOLEAN);
    }
}
