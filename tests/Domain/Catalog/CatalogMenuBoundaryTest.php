<?php

namespace Tests\Domain\Catalog;

use App\Domain\Supporting\Catalog\Entity\Category;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Entity\Tag;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use App\Domain\Supporting\Menu\Entity\BranchCategoryPlacement;
use App\Domain\Supporting\Menu\Entity\BranchSetOffer;
use PHPUnit\Framework\TestCase;

final class CatalogMenuBoundaryTest extends TestCase
{
    public function test_branch_placement_does_not_own_category_name(): void
    {
        $category = Category::restore(1, 'Роллы', 'rolls', true, 0);
        $placement = new BranchCategoryPlacement(
            branchId: 2,
            categoryId: $category->id(),
            sortOrder: 3,
            isIncluded: true,
        );

        $this->assertSame(1, $placement->categoryId());
        $this->assertSame(2, $placement->branchId());
        $this->assertSame('Роллы', $category->name());
        $this->assertTrue($placement->isIncluded());
    }

    public function test_set_composition_in_catalog_branch_offer_only_price_availability(): void
    {
        $set = Set::create(
            name: 'Комбо',
            slug: 'kombo',
            description: null,
            status: SetStatus::Active,
            lines: [new SetLine(10, 2), new SetLine(11, 1)],
        );
        $set->assignId(5);

        $offer = new BranchSetOffer(
            branchId: 2,
            setId: $set->id(),
            isAvailable: true,
            priceKopecks: 99_00,
        );

        $this->assertCount(2, $set->lines());
        $this->assertSame(10, $set->lines()[0]->productId());
        $this->assertSame(9900, $offer->priceKopecks());
        $this->assertTrue($offer->isAvailable());
        $this->assertSame(5, $offer->setId());
    }

    public function test_tag_dictionary_global_without_branch_id(): void
    {
        $tag = Tag::create('hit', 'Хит', 'amber', true, 1);
        $tag->assignId(9);

        $this->assertSame('hit', $tag->code());
        $this->assertSame(9, $tag->id());
        $this->assertTrue($tag->isActive());
    }
}
