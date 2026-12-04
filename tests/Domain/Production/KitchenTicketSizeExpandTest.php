<?php

namespace Tests\Domain\Production;

use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Enum\ProductSizeUnit;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\ValueObject\ProductSize;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use App\Infrastructure\Production\Service\KitchenTicketProductionLinesExpander;
use PHPUnit\Framework\TestCase;

final class KitchenTicketSizeExpandTest extends TestCase
{
    public function test_expander_keeps_size_on_regular_and_set_member(): void
    {
        $product = Product::restore(
            id: 10,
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
        $set = Set::create(
            name: 'Комбо',
            slug: 'kombo',
            description: null,
            status: SetStatus::Active,
            lines: [new SetLine(10, 2, '8pcs')],
        );
        $set->assignId(5);

        $sets = $this->createMock(SetRepository::class);
        $sets->method('findById')->willReturn($set);

        $catalog = $this->createMock(CatalogItemRepository::class);
        $catalog->method('findProductById')->willReturn($product);

        $productTags = $this->createMock(ProductTagRepository::class);
        $productTags->method('findTagCodesByProductIds')->willReturn([]);

        $expander = new KitchenTicketProductionLinesExpander($sets, $catalog, $productTags);
        $lines = $expander->expand(1, [
            [
                'product_id' => 10,
                'name' => 'Филадельфия · 8 шт',
                'quantity' => 1,
                'line_type' => OrderLineType::Regular->value,
                'size_code' => '8pcs',
                'size_label' => '8 шт',
            ],
            [
                'product_id' => 5,
                'name' => 'Комбо',
                'quantity' => 1,
                'line_type' => OrderLineType::Set->value,
            ],
        ]);

        $this->assertCount(2, $lines);
        $this->assertSame('8pcs', $lines[0]->sizeCode());
        $this->assertSame('8 шт', $lines[0]->sizeLabel());
        $this->assertSame(10, $lines[1]->productId());
        $this->assertSame('8pcs', $lines[1]->sizeCode());
        $this->assertSame('Филадельфия · 8 шт', $lines[1]->name());
        $this->assertSame(2, $lines[1]->quantity());
        $this->assertSame(5, $lines[1]->setId());
    }
}
