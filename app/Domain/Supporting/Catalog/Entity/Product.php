<?php

namespace App\Domain\Supporting\Catalog\Entity;

use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\ValueObject\Nutrition;
use App\Domain\Supporting\Catalog\ValueObject\ProductImage;
use InvalidArgumentException;
use LogicException;

/**
 * Товар каталога — справочник без цен, категорий, тегов, филиалов и меню.
 * Цены и доступность живут в Menu; Catalog хранит только Product + TechCard.
 */
final class Product
{
    /**
     * @param  list<string>  $ingredients
     * @param  list<ProductImage>  $images
     */
    private function __construct(
        private ?int $id,
        private readonly string $name,
        private readonly string $slug,
        private readonly ?string $sku,
        private readonly ProductStatus $status,
        private readonly bool $isSystem,
        private readonly bool $isRoll,
        private readonly ?string $description,
        private readonly ?Nutrition $nutrition,
        private readonly array $ingredients,
        private readonly array $images,
        private readonly ?int $weight,
    ) {}

    /**
     * Новый товар (ещё без id; slug назначит репозиторий при save).
     *
     * @param  list<string>  $ingredients
     */
    public static function create(
        string $name,
        ProductStatus $status,
        bool $isRoll = false,
        ?string $description = null,
        ?string $sku = null,
        ?Nutrition $nutrition = null,
        array $ingredients = [],
        ?int $weight = null,
    ): self {
        return new self(
            id: null,
            name: self::requireName($name),
            slug: '',
            sku: self::normalizeSku($sku),
            status: $status,
            isSystem: false,
            isRoll: $isRoll,
            description: self::normalizeDescription($description),
            nutrition: $nutrition,
            ingredients: self::normalizeIngredients($ingredients),
            images: [],
            weight: self::normalizeWeight($weight),
        );
    }

    /**
     * Восстановление из persistence / обновление существующего.
     *
     * @param  list<string>  $ingredients
     * @param  list<ProductImage>  $images
     */
    public static function restore(
        int $id,
        string $name,
        string $slug,
        ?string $sku,
        ProductStatus $status,
        bool $isSystem,
        bool $isRoll,
        ?string $description,
        ?Nutrition $nutrition,
        array $ingredients = [],
        array $images = [],
        ?int $weight = null,
    ): self {
        if ($id < 1) {
            throw new InvalidArgumentException('id товара должен быть положительным.');
        }

        return new self(
            id: $id,
            name: self::requireName($name),
            slug: trim($slug),
            sku: self::normalizeSku($sku),
            status: $status,
            isSystem: $isSystem,
            isRoll: $isRoll,
            description: self::normalizeDescription($description),
            nutrition: $nutrition,
            ingredients: self::normalizeIngredients($ingredients),
            images: self::normalizeImages($images),
            weight: self::normalizeWeight($weight),
        );
    }

    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new LogicException('id товара уже назначен.');
        }

        if ($id < 1) {
            throw new InvalidArgumentException('id товара должен быть положительным.');
        }

        $this->id = $id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new LogicException('Товар ещё не сохранён.');
        }

        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function sku(): ?string
    {
        return $this->sku;
    }

    public function status(): ProductStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isSystem(): bool
    {
        return $this->isSystem;
    }

    public function isRoll(): bool
    {
        return $this->isRoll;
    }

    public function weight(): ?int
    {
        return $this->weight;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function nutrition(): ?Nutrition
    {
        return $this->nutrition;
    }

    /**
     * @return list<string>
     */
    public function ingredients(): array
    {
        return $this->ingredients;
    }

    /**
     * @return list<ProductImage>
     */
    public function images(): array
    {
        return $this->images;
    }

    /**
     * Системный товар нельзя удалить из справочника.
     */
    public function assertCanDelete(): void
    {
        if ($this->isSystem) {
            throw new InvalidArgumentException('Системный товар нельзя удалить.');
        }
    }

    private static function requireName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Нужно название товара.');
        }

        return $name;
    }

    private static function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        return $description !== '' ? $description : null;
    }

    private static function normalizeSku(?string $sku): ?string
    {
        if ($sku === null) {
            return null;
        }

        $sku = trim($sku);

        return $sku !== '' ? $sku : null;
    }

    private static function normalizeWeight(?int $weight): ?int
    {
        if ($weight === null) {
            return null;
        }

        if ($weight < 1) {
            return null;
        }

        return $weight;
    }

    /**
     * @param  list<string>  $ingredients
     * @return list<string>
     */
    private static function normalizeIngredients(array $ingredients): array
    {
        $normalized = [];
        foreach ($ingredients as $value) {
            $name = trim((string) $value);
            if ($name !== '') {
                $normalized[] = $name;
            }
        }

        return $normalized;
    }

    /**
     * @param  list<ProductImage>  $images
     * @return list<ProductImage>
     */
    private static function normalizeImages(array $images): array
    {
        $normalized = [];
        foreach ($images as $image) {
            if (! $image instanceof ProductImage) {
                throw new InvalidArgumentException('Изображение товара должно быть ProductImage.');
            }
            $normalized[] = $image;
        }

        return $normalized;
    }
}
