<?php

namespace App\Application\Catalog\Presenter;

use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\TechCard;
use App\Domain\Supporting\Catalog\Port\CatalogImageStorage;
use App\Domain\Supporting\Catalog\ValueObject\Nutrition;
use App\Domain\Supporting\Catalog\ValueObject\ProductImage;

/**
 * Единый формат ответа каталога для витрины и админки (товар без цен).
 * Теги/цена приходят снаружи из Menu — сюда не клеим.
 */
final class CatalogPresenter
{
    public function __construct(
        private readonly CatalogImageStorage $imageStorage,
    ) {}

    /**
     * @param  list<array{code: string, label: string, color: string}>  $tags  теги снаружи (Menu филиала)
     * @return array<string, mixed>
     */
    public function product(Product $product, array $tags = [], ?TechCard $techCard = null): array
    {
        return [
            'id' => $product->id(),
            'kind' => 'product',
            'name' => $product->name(),
            'slug' => $product->slug(),
            'sku' => $product->sku(),
            'status' => $product->status()->value,
            'weight' => $product->weight(),
            'description' => $product->description(),
            'nutrition' => $this->nutrition($product->nutrition()),
            'ingredients' => $product->ingredients(),
            'tech_card_search' => $this->techCardSearchText($techCard),
            'tags' => $tags,
            'images' => $this->images($product->images()),
            'size_grid' => $this->sizeGrid($product),
        ];
    }

    /**
     * Плоская строка для клиентского поиска по техкарте (имена ingredient_ref).
     */
    public function techCardSearchText(?TechCard $techCard): string
    {
        if (! $techCard instanceof TechCard || $techCard->isEmpty()) {
            return '';
        }

        $parts = [];
        foreach ($techCard->lines() as $line) {
            $ref = trim($line->ingredientRef());
            if ($ref !== '') {
                $parts[] = $ref;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Упрощённый снимок товара для админ-списка.
     *
     * @return array<string, mixed>
     */
    public function adminProduct(Product $product): array
    {
        return [
            'id' => $product->id(),
            'name' => $product->name(),
            'weight' => $product->weight(),
            'status' => $product->status()->value,
            'description' => $product->description(),
            'sku' => $product->sku(),
            'size_grid' => $this->sizeGrid($product),
        ];
    }

    /**
     * @param  list<array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}>  $images
     * @return array<string, mixed>
     */
    /**
     * @param  list<TechCard>  $techCards
     * @param  list<int>  $tagIds
     */
    public function adminProductDetail(
        Product $product,
        array $images,
        ?TechCard $techCard = null,
        array $techCards = [],
        array $tagIds = [],
    ): array {
        $cards = $techCards;
        if ($cards === [] && $techCard instanceof TechCard) {
            $cards = [$techCard];
        }

        return [
            'id' => $product->id(),
            'name' => $product->name(),
            'slug' => $product->slug(),
            'sku' => $product->sku(),
            'status' => $product->status()->value,
            'description' => $product->description(),
            'weight' => $product->weight(),
            'ingredients' => $product->ingredients(),
            'nutrition' => $this->nutrition($product->nutrition()),
            'images' => array_map(fn (array $image): array => $this->adminImage($image), $images),
            'tech_card' => $this->techCard($techCard),
            'size_grid' => $this->sizeGrid($product),
            'tech_cards' => array_map(fn (TechCard $card): array => $this->techCard($card) + [
                'size_code' => $card->sizeCode(),
            ], $cards),
            'tag_ids' => array_values($tagIds),
        ];
    }

    /**
     * @return list<array{code: string, label: string, unit: string, amount: float|null, sort_order: int, is_active: bool}>
     */
    public function sizeGrid(Product $product): array
    {
        $out = [];
        foreach ($product->sizeGrid() as $size) {
            $out[] = [
                'code' => $size->code(),
                'label' => $size->label(),
                'unit' => $size->unit()->value,
                'amount' => $size->amount(),
                'sort_order' => $size->sortOrder(),
                'is_active' => $size->isActive(),
            ];
        }

        return $out;
    }

    /**
     * @param  array{id: int, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}  $image
     * @return array{id: int, url: string, path: string, sort_order: int, focus_x: float|null, focus_y: float|null}
     */
    public function adminImage(array $image): array
    {
        $path = (string) ($image['path'] ?? '');

        return [
            'id' => (int) ($image['id'] ?? 0),
            'url' => $this->imageStorage->publicUrl($path),
            'path' => $path,
            'sort_order' => (int) ($image['sort_order'] ?? 0),
            'focus_x' => $image['focus_x'] ?? null,
            'focus_y' => $image['focus_y'] ?? null,
        ];
    }

    /**
     * @param  array{path: string, focus_x: float|null, focus_y: float|null}|null  $primary
     * @return array{image_url: string, image_focus_x: float|null, image_focus_y: float|null}
     */
    public function adminPrimaryImage(?array $primary): array
    {
        if (! is_array($primary)) {
            return [
                'image_url' => '',
                'image_focus_x' => null,
                'image_focus_y' => null,
            ];
        }

        $path = (string) ($primary['path'] ?? '');

        return [
            'image_url' => $this->imageStorage->publicUrl($path),
            'image_focus_x' => $primary['focus_x'] ?? null,
            'image_focus_y' => $primary['focus_y'] ?? null,
        ];
    }

    /**
     * @return array{lines: list<array{ingredient_ref: string, quantity: float, unit: string}>}
     */
    private function techCard(?TechCard $techCard): array
    {
        if (! $techCard instanceof TechCard) {
            return ['lines' => []];
        }

        $lines = [];
        foreach ($techCard->lines() as $line) {
            $lines[] = [
                'ingredient_ref' => $line->ingredientRef(),
                'quantity' => $line->quantity(),
                'unit' => $line->unit(),
            ];
        }

        return ['lines' => $lines];
    }

    /**
     * @param  list<ProductImage>  $images
     * @return list<array{variants: list<array{size: string, path: string, width: int}>, focus: array{x: float, y: float}}>
     */
    private function images(array $images): array
    {
        $mapped = [];
        foreach ($images as $image) {
            if (! $image instanceof ProductImage) {
                continue;
            }

            $path = $image->path();
            if ($path === '') {
                continue;
            }

            $mapped[] = [
                'variants' => [
                    ['size' => 'thumb', 'path' => $path, 'width' => 300],
                    ['size' => 'medium', 'path' => $path, 'width' => 800],
                    ['size' => 'large', 'path' => $path, 'width' => 1200],
                ],
                'focus' => $image->focusPayload(),
            ];
        }

        return $mapped;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function nutrition(?Nutrition $nutrition): ?array
    {
        if (! $nutrition instanceof Nutrition) {
            return null;
        }

        return [
            'calories' => $nutrition->calories(),
            'proteins' => $nutrition->proteins(),
            'fats' => $nutrition->fats(),
            'carbs' => $nutrition->carbs(),
            'basis' => $nutrition->basis(),
        ];
    }
}
