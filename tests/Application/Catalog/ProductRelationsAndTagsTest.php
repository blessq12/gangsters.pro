<?php

namespace Tests\Application\Catalog;

use App\Application\Catalog\Command\ReplaceProductRelationsUseCase;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductRelationRepository;
use PHPUnit\Framework\TestCase;

final class ProductRelationsAndTagsTest extends TestCase
{
    public function test_replace_relations_is_directed_a_to_b(): void
    {
        $products = $this->createMock(CatalogItemRepository::class);
        $products->method('findProductById')->willReturnCallback(
            static function (int $id): ?Product {
                if (! in_array($id, [1, 2, 3], true)) {
                    return null;
                }

                return Product::restore(
                    id: $id,
                    name: 'P'.$id,
                    slug: 'p'.$id,
                    sku: null,
                    status: ProductStatus::Active,
                    description: null,
                    nutrition: null,
                );
            },
        );

        /** @var array<int, list<int>> $stored */
        $stored = [];
        $relations = $this->createMock(ProductRelationRepository::class);
        $relations->method('replaceForProduct')->willReturnCallback(
            function (int $from, array $to) use (&$stored): void {
                $stored[$from] = array_values($to);
            },
        );
        $relations->method('listRelatedIds')->willReturnCallback(
            function (int $from) use (&$stored): array {
                return $stored[$from] ?? [];
            },
        );

        $useCase = new ReplaceProductRelationsUseCase($products, $relations);
        $result = $useCase->execute(1, [2, 3, 1, 2]);

        $this->assertSame(1, $result['product_id']);
        $this->assertSame([2, 3], $result['related_product_ids']);
        $this->assertSame([], $relations->listRelatedIds(2));
    }
}