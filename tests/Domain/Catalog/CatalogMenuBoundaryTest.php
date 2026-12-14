<?php

namespace Tests\Domain\Catalog;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\ItemPrice;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\SetPrice;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\ProductFlagCodes;
use App\Domain\Supporting\Catalog\ValueObject\ProductFlags;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use PHPUnit\Framework\TestCase;

final class CatalogMenuBoundaryTest extends TestCase
{
    public function test_category_owns_vitrine_flag_separately_from_active(): void
    {
        $category = Category::restore(1, 'Роллы', 'rolls', true, 0, true);

        $this->assertSame('Роллы', $category->name());
        $this->assertTrue($category->isActive());
        $this->assertTrue($category->isOnVitrine());
    }

    public function test_set_composition_in_catalog_price_only_availability(): void
    {
        $set = Set::create(
            name: 'Комбо',
            slug: 'kombo',
            description: null,
            status: SetStatus::Active,
            lines: [new SetLine(10, 2), new SetLine(11, 1)],
        );
        $set->assignId(5);

        $price = new SetPrice(
            setId: $set->id(),
            isAvailable: true,
            priceKopecks: 99_00,
        );

        $this->assertCount(2, $set->lines());
        $this->assertSame(10, $set->lines()[0]->productId());
        $this->assertSame(9900, $price->priceKopecks());
        $this->assertTrue($price->isAvailable());
        $this->assertSame(5, $price->setId());
    }

    public function test_item_price_without_branch_id(): void
    {
        $price = new ItemPrice(
            productId: 7,
            isAvailable: true,
            priceKopecks: 450_00,
            sizeCode: 'std',
        );

        $this->assertSame(7, $price->productId());
        $this->assertSame('std', $price->sizeCode());
        $this->assertSame(45000, $price->priceKopecks());
    }

    public function test_product_flags_expose_pool_codes_for_order_snapshot(): void
    {
        $flags = new ProductFlags(isRoll: true, isComplement: true);

        $this->assertTrue($flags->isRoll());
        $this->assertSame(
            [ProductFlagCodes::ROLL, ProductFlagCodes::COMPLEMENT],
            $flags->codes(),
        );
    }
}
