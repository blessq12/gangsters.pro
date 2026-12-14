<?php

namespace App\Application\Catalog\Command;

use App\Application\Catalog\DTO\SaveProductDto;
use App\Application\Catalog\Support\CatalogImageWriteHelper;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\TechCard;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\TechCardRepository;
use App\Domain\Supporting\Catalog\Enum\ProductSizeUnit;
use App\Domain\Supporting\Catalog\ValueObject\Nutrition;
use App\Domain\Supporting\Catalog\ValueObject\ProductFlags;
use App\Domain\Supporting\Catalog\ValueObject\ProductSize;
use App\Domain\Supporting\Catalog\ValueObject\TechCardLine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class SaveProductUseCase
{
    public function __construct(
        private readonly CatalogItemRepository $items,
        private readonly TechCardRepository $techCards,
        private readonly CatalogImageWriteHelper $images,
        private readonly CatalogImageStorage $imageStorage,
    ) {}

    /**
     * @return array{id: int}
     */
    public function execute(SaveProductDto $dto): array
    {
        $status = ProductStatus::tryFrom($dto->status);
        if ($status === null) {
            throw new \InvalidArgumentException('Некорректный статус товара.');
        }

        $nutrition = $this->resolveNutrition($dto->nutrition);
        $storedPaths = [];

        try {
            $id = DB::transaction(function () use (
                $dto,
                $status,
                $nutrition,
                &$storedPaths,
            ): int {
                $product = $this->buildProduct($dto, $status, $nutrition);
                $this->items->save($product);
                $itemId = $product->id();

                foreach ($dto->deletedImageIds as $imageId) {
                    $this->items->deleteItemImage($itemId, (int) $imageId);
                }

                foreach ($dto->existingImages as $image) {
                    $imageId = (int) ($image['id'] ?? 0);
                    if ($imageId < 1) {
                        continue;
                    }
                    [$focusX, $focusY] = $this->images->focusPair(
                        isset($image['focus_x']) ? (float) $image['focus_x'] : null,
                        isset($image['focus_y']) ? (float) $image['focus_y'] : null,
                    );
                    $this->items->updateItemImage(
                        $itemId,
                        $imageId,
                        $focusX,
                        $focusY,
                        isset($image['sort_order']) ? (int) $image['sort_order'] : null,
                    );
                }

                foreach ($dto->newImages as $row) {
                    $file = $row['file'] ?? null;
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }
                    $path = $this->images->storeUploaded($itemId, $file);
                    $storedPaths[] = $path;

                    [$focusX, $focusY] = $this->images->focusPair(
                        array_key_exists('focus_x', $row) && $row['focus_x'] !== null
                            ? (float) $row['focus_x']
                            : null,
                        array_key_exists('focus_y', $row) && $row['focus_y'] !== null
                            ? (float) $row['focus_y']
                            : null,
                    );

                    $created = $this->items->addItemImage($itemId, $path, $focusX, $focusY);
                    if (isset($row['sort_order']) && $row['sort_order'] !== null) {
                        $this->items->updateItemImage(
                            $itemId,
                            (int) $created['id'],
                            $focusX,
                            $focusY,
                            (int) $row['sort_order'],
                        );
                    }
                }

                foreach ($this->resolveTechCardsPayload($dto) as $cardPayload) {
                    $techLines = [];
                    foreach ($cardPayload['lines'] as $row) {
                        $techLines[] = new TechCardLine(
                            ingredientRef: (string) ($row['ingredient_ref'] ?? ''),
                            quantity: (float) ($row['quantity'] ?? 0),
                            unit: (string) ($row['unit'] ?? ''),
                        );
                    }
                    $this->techCards->save(TechCard::forProduct(
                        $itemId,
                        $techLines,
                        $cardPayload['size_code'],
                    ));
                }

                return $itemId;
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                $this->imageStorage->delete($path);
            }
            throw $exception;
        }

        return ['id' => $id];
    }

    private function buildProduct(SaveProductDto $dto, ProductStatus $status, ?Nutrition $nutrition): Product
    {
        $sizeGrid = $this->mapSizeGrid($dto->sizeGrid);
        $flags = $this->flagsFromDto($dto);

        if ($dto->id === null) {
            return Product::create(
                name: $dto->name,
                status: $status,
                description: $dto->description,
                sku: $dto->sku,
                nutrition: $nutrition,
                ingredients: $dto->ingredients,
                weight: $dto->weight,
                sizeGrid: $sizeGrid,
                flags: $flags,
            );
        }

        $existing = $this->items->findProductById($dto->id);
        if ($existing === null) {
            throw new \InvalidArgumentException('Товар не найден.');
        }

        return Product::restore(
            id: $existing->id(),
            name: $dto->name,
            slug: $existing->slug(),
            sku: $dto->sku,
            status: $status,
            description: $dto->description,
            nutrition: $nutrition,
            ingredients: $dto->ingredients,
            images: $existing->images(),
            weight: $dto->weight,
            sizeGrid: $sizeGrid,
            flags: $flags,
        );
    }

    private function flagsFromDto(SaveProductDto $dto): ProductFlags
    {
        return new ProductFlags(
            isRoll: $dto->isRoll,
            isHot: $dto->isHot,
            isComplement: $dto->isComplement,
            isGift: $dto->isGift,
            isAccompanying: $dto->isAccompanying,
            isOnVitrine: $dto->isOnVitrine,
        );
    }

    /**
     * @param  list<array{code: string, label: string, unit: string, amount?: float|null, sort_order?: int, is_active?: bool}>  $raw
     * @return list<ProductSize>
     */
    private function mapSizeGrid(array $raw): array
    {
        $sizes = [];
        foreach ($raw as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $unit = ProductSizeUnit::tryFrom((string) ($row['unit'] ?? ''));
            if ($unit === null) {
                throw new \InvalidArgumentException('Некорректная единица размера: '.($row['unit'] ?? ''));
            }
            $amount = array_key_exists('amount', $row) && $row['amount'] !== null && $row['amount'] !== ''
                ? (float) $row['amount']
                : null;
            $sizes[] = new ProductSize(
                code: (string) ($row['code'] ?? ''),
                label: (string) ($row['label'] ?? ''),
                unit: $unit,
                amount: $amount,
                sortOrder: isset($row['sort_order']) ? (int) $row['sort_order'] : $index,
                isActive: (bool) ($row['is_active'] ?? true),
            );
        }

        return $sizes;
    }

    /**
     * @return list<array{size_code: string|null, lines: list<array{ingredient_ref: string, quantity: float, unit: string}>}>
     */
    private function resolveTechCardsPayload(SaveProductDto $dto): array
    {
        if ($dto->techCards !== []) {
            $out = [];
            foreach ($dto->techCards as $card) {
                if (! is_array($card)) {
                    continue;
                }
                $sizeCode = isset($card['size_code']) ? trim((string) $card['size_code']) : '';
                $lines = is_array($card['lines'] ?? null) ? $card['lines'] : [];
                $out[] = [
                    'size_code' => $sizeCode !== '' ? $sizeCode : null,
                    'lines' => $lines,
                ];
            }

            return $out;
        }

        return [[
            'size_code' => null,
            'lines' => $dto->techCardLines,
        ]];
    }

    /**
     * @param  array{calories?: float|int, proteins?: float|int, fats?: float|int, carbs?: float|int, basis?: string}|null  $raw
     */
    private function resolveNutrition(?array $raw): ?Nutrition
    {
        if ($raw === null) {
            return null;
        }

        $calories = (float) ($raw['calories'] ?? 0);
        $proteins = (float) ($raw['proteins'] ?? 0);
        $fats = (float) ($raw['fats'] ?? 0);
        $carbs = (float) ($raw['carbs'] ?? 0);

        if ($calories <= 0 && $proteins <= 0 && $fats <= 0 && $carbs <= 0) {
            return null;
        }

        return new Nutrition(
            calories: $calories,
            proteins: $proteins,
            fats: $fats,
            carbs: $carbs,
            basis: (string) ($raw['basis'] ?? 'per_100g'),
        );
    }
}
