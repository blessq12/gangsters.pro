<?php

namespace App\Infrastructure\Catalog\Mapper;

use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Enum\ProductSizeUnit;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\ValueObject\Nutrition;
use App\Domain\Supporting\Catalog\ValueObject\ProductFlags;
use App\Domain\Supporting\Catalog\ValueObject\ProductImage;
use App\Domain\Supporting\Catalog\ValueObject\ProductSize;
use App\Infrastructure\Catalog\Model\CatalogItemModel;
use App\Infrastructure\Catalog\Model\CatalogItemSizeModel;

final class CatalogProductMapper
{
    /**
     * @param  list<ProductImage>  $images
     * @param  list<ProductSize>  $sizes
     */
    public function toDomain(CatalogItemModel $row, array $images = [], array $sizes = []): Product
    {
        return Product::restore(
            id: (int) $row->id,
            name: (string) $row->name,
            slug: (string) $row->slug,
            sku: $this->resolveSku($row),
            status: $this->resolveStatus($row),
            description: $row->description !== null ? (string) $row->description : null,
            nutrition: $this->resolveNutrition($row),
            ingredients: $this->resolveIngredients($row),
            images: $images,
            weight: $this->resolveWeight($row),
            sizeGrid: $sizes !== [] ? $sizes : $this->sizesFromRelation($row),
            flags: $this->resolveFlags($row),
        );
    }

    public function sizeToDomain(CatalogItemSizeModel $row): ProductSize
    {
        return new ProductSize(
            code: (string) $row->code,
            label: (string) $row->label,
            unit: ProductSizeUnit::from((string) $row->unit),
            amount: $row->amount !== null ? (float) $row->amount : null,
            sortOrder: (int) $row->sort_order,
            isActive: (bool) $row->is_active,
        );
    }

    /**
     * @return list<ProductSize>
     */
    private function sizesFromRelation(CatalogItemModel $row): array
    {
        if (! $row->relationLoaded('sizes')) {
            return [];
        }
        $out = [];
        foreach ($row->sizes as $sizeRow) {
            if ($sizeRow instanceof CatalogItemSizeModel) {
                $out[] = $this->sizeToDomain($sizeRow);
            }
        }

        return $out;
    }

    /**
     * @return array{
     *   name: string,
     *   status: string,
     *   description: string|null,
     *   weight: int|null,
     *   sku: string|null,
     *   ingredients: list<string>|null,
     *   nutrition: array{calories: float, proteins: float, fats: float, carbs: float, basis: string}|null,
     *   archived_at: \DateTimeInterface|null,
     *   is_roll: bool,
     *   is_hot: bool,
     *   is_complement: bool,
     *   is_gift: bool,
     *   is_accompanying: bool,
     *   is_on_vitrine: bool
     * }
     */
    public function toPersistence(Product $product): array
    {
        $nutrition = $product->nutrition();
        $flags = $product->flags()->toArray();

        return [
            'name' => $product->name(),
            'status' => $product->status()->value,
            'description' => $product->description(),
            'weight' => $product->weight(),
            'sku' => $product->sku(),
            'ingredients' => $product->ingredients(),
            'nutrition' => $nutrition instanceof Nutrition
                ? [
                    'calories' => $nutrition->calories(),
                    'proteins' => $nutrition->proteins(),
                    'fats' => $nutrition->fats(),
                    'carbs' => $nutrition->carbs(),
                    'basis' => $nutrition->basis(),
                ]
                : null,
            'archived_at' => $product->status() === ProductStatus::Archived ? now() : null,
            'is_roll' => $flags['is_roll'],
            'is_hot' => $flags['is_hot'],
            'is_complement' => $flags['is_complement'],
            'is_gift' => $flags['is_gift'],
            'is_accompanying' => $flags['is_accompanying'],
            'is_on_vitrine' => $flags['is_on_vitrine'],
        ];
    }

    private function resolveFlags(CatalogItemModel $row): ProductFlags
    {
        return new ProductFlags(
            isRoll: (bool) ($row->is_roll ?? false),
            isHot: (bool) ($row->is_hot ?? false),
            isComplement: (bool) ($row->is_complement ?? false),
            isGift: (bool) ($row->is_gift ?? false),
            isAccompanying: (bool) ($row->is_accompanying ?? false),
            isOnVitrine: (bool) ($row->is_on_vitrine ?? false),
        );
    }

    private function resolveWeight(CatalogItemModel $row): ?int
    {
        if ($row->weight === null) {
            return null;
        }

        $grams = (int) $row->weight;

        return $grams > 0 ? $grams : null;
    }

    private function resolveSku(CatalogItemModel $row): ?string
    {
        $sku = trim((string) ($row->sku ?? ''));

        return $sku !== '' ? $sku : null;
    }

    /**
     * @return list<string>
     */
    private function resolveIngredients(CatalogItemModel $row): array
    {
        $raw = $row->ingredients;

        if (! is_array($raw)) {
            return [];
        }

        $ingredients = [];

        foreach ($raw as $value) {
            $name = trim((string) $value);

            if ($name === '') {
                continue;
            }

            $ingredients[] = $name;
        }

        return $ingredients;
    }

    private function resolveStatus(CatalogItemModel $row): ProductStatus
    {
        if ($row->archived_at !== null) {
            return ProductStatus::Archived;
        }

        $status = strtolower((string) $row->status);

        return $status === ProductStatus::Active->value
            ? ProductStatus::Active
            : ProductStatus::Archived;
    }

    private function resolveNutrition(CatalogItemModel $row): ?Nutrition
    {
        $raw = $row->nutrition;
        if (! is_array($raw)) {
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
