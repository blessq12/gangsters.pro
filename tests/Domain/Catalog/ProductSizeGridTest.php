<?php

namespace Tests\Domain\Catalog;

use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\TechCard;
use App\Domain\Supporting\Catalog\Enum\ProductSizeUnit;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\ValueObject\ProductSize;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use App\Domain\Supporting\Catalog\ValueObject\TechCardLine;
use App\Domain\Supporting\Menu\Entity\BranchMenuItem;
use PHPUnit\Framework\TestCase;

final class ProductSizeGridTest extends TestCase
{
    public function test_product_without_grid_is_legacy_implicit_size(): void
    {
        $product = Product::create(
            name: 'Мисо суп',
            status: ProductStatus::Active,
            weight: 300,
        );

        $this->assertFalse($product->hasSizeGrid());
        $this->assertSame([], $product->sizeGrid());
    }

    public function test_product_size_grid_is_per_product_not_global(): void
    {
        $soup = Product::restore(
            id: 1,
            name: 'Мисо суп',
            slug: 'miso',
            sku: null,
            status: ProductStatus::Active,
            description: null,
            nutrition: null,
            sizeGrid: [
                new ProductSize('300g', '300 г', ProductSizeUnit::G, 300.0, 0),
                new ProductSize('500g', '500 г', ProductSizeUnit::G, 500.0, 1),
            ],
        );
        $rolls = Product::restore(
            id: 2,
            name: 'Филадельфия',
            slug: 'phila',
            sku: null,
            status: ProductStatus::Active,
            description: null,
            nutrition: null,
            sizeGrid: [
                new ProductSize('8pcs', '8 шт', ProductSizeUnit::Pcs, 8.0, 0),
            ],
        );

        $this->assertTrue($soup->hasSizeGrid());
        $this->assertSame('300g', $soup->requireActiveSize('300g')->code());
        $this->assertSame('8pcs', $rolls->requireActiveSize('8pcs')->code());
        $this->assertNull($soup->findSize('8pcs'));
    }

    public function test_tech_card_norms_differ_by_size_code(): void
    {
        $small = TechCard::forProduct(1, [
            new TechCardLine('rice', 80.0, 'g'),
        ], '8pcs');
        $large = TechCard::forProduct(1, [
            new TechCardLine('rice', 160.0, 'g'),
        ], '16pcs');

        $this->assertSame('8pcs', $small->sizeCode());
        $this->assertSame('16pcs', $large->sizeCode());
        $this->assertSame(80.0, $small->lines()[0]->quantity());
        $this->assertSame(160.0, $large->lines()[0]->quantity());
    }

    public function test_branch_offers_have_distinct_prices_per_size(): void
    {
        $small = new BranchMenuItem(2, 10, true, 199_00, null, '300g');
        $large = new BranchMenuItem(2, 10, true, 299_00, null, '500g');

        $this->assertSame('300g', $small->sizeCode());
        $this->assertSame(19900, $small->priceKopecks());
        $this->assertSame(29900, $large->priceKopecks());
    }

    public function test_set_line_requires_member_size_code_when_grid_exists(): void
    {
        $set = Set::create(
            name: 'Комбо',
            slug: 'kombo',
            description: null,
            status: SetStatus::Active,
            lines: [
                new SetLine(10, 1, '8pcs'),
                new SetLine(11, 1, null),
            ],
        );

        $this->assertSame('8pcs', $set->lines()[0]->sizeCode());
        $this->assertNull($set->lines()[1]->sizeCode());
    }

    public function test_order_line_freezes_size_meta_and_priced_name(): void
    {
        $line = new OrderLine(
            productId: 10,
            name: 'Мисо суп · 300 г',
            unitPriceKopecks: 199_00,
            quantity: 2,
            lineType: OrderLineType::Regular,
            isHot: true,
            sizeCode: '300g',
            sizeLabel: '300 г',
        );

        $this->assertSame('300g', $line->sizeCode());
        $this->assertSame('300 г', $line->sizeLabel());
        $this->assertSame(39800, $line->lineTotalKopecks());
        $this->assertStringContainsString('300 г', $line->name());
    }

    public function test_order_line_without_size_still_valid_for_legacy_product(): void
    {
        $line = new OrderLine(
            productId: 3,
            name: 'Васаби',
            unitPriceKopecks: 50_00,
            quantity: 1,
            lineType: OrderLineType::Regular,
        );

        $this->assertNull($line->sizeCode());
        $this->assertNull($line->sizeLabel());
    }
}
