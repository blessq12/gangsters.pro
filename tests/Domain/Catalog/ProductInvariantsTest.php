<?php

namespace Tests\Domain\Catalog;

use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\TechCard;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\ValueObject\Nutrition;
use App\Domain\Supporting\Catalog\ValueObject\ProductImage;
use App\Domain\Supporting\Catalog\ValueObject\TechCardLine;
use PHPUnit\Framework\TestCase;

final class ProductInvariantsTest extends TestCase
{
    public function test_create_требует_имя(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Product::create(name: '  ', status: ProductStatus::Active);
    }

    public function test_флаги_is_roll_и_is_hot_по_умолчанию_false(): void
    {
        $product = Product::create(name: 'Ролл', status: ProductStatus::Active);

        $this->assertFalse($product->isHot());
        $this->assertFalse($product->isRoll());
    }

    public function test_флаг_is_hot_на_create(): void
    {
        $product = Product::create(
            name: 'Суп',
            status: ProductStatus::Active,
            isHot: true,
        );

        $this->assertTrue($product->isHot());
        $this->assertFalse($product->isRoll());
    }

    public function test_assign_id_один_раз(): void
    {
        $product = Product::create(name: 'Ролл', status: ProductStatus::Active);
        $product->assignId(10);
        $this->assertSame(10, $product->id());

        $this->expectException(\LogicException::class);
        $product->assignId(11);
    }

    public function test_nutrition_не_отрицательная(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Nutrition(calories: -1, proteins: 0, fats: 0, carbs: 0);
    }

    public function test_product_image_требует_path_и_пару_focus(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ProductImage(path: '', sortOrder: 0);
    }

    public function test_product_image_focus_только_парой(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ProductImage(path: 'a.jpg', sortOrder: 0, focusX: 10.0, focusY: null);
    }

    public function test_tech_card_empty_и_line_validation(): void
    {
        $empty = TechCard::forProduct(1, []);
        $this->assertTrue($empty->isEmpty());

        $this->expectException(\InvalidArgumentException::class);
        new TechCardLine(ingredientRef: '', quantity: 1, unit: 'g');
    }

    public function test_tech_card_line_quantity_positive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TechCardLine(ingredientRef: 'рис', quantity: 0, unit: 'g');
    }

    public function test_archive_status_на_create(): void
    {
        $product = Product::create(name: 'Архив', status: ProductStatus::Archived);
        $this->assertSame(ProductStatus::Archived, $product->status());
        $this->assertFalse($product->isActive());
    }
}
