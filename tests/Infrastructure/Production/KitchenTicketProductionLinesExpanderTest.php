<?php

namespace Tests\Infrastructure\Production;

use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Production\Entity\KitchenTicket;
use App\Domain\Core\Production\Enum\KitchenTicketLineStatus;
use App\Domain\Core\Production\ValueObject\KitchenTicketLine;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Entity\Set;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Catalog\Repository\ProductTagRepository;
use App\Domain\Supporting\Catalog\Repository\SetRepository;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;
use App\Infrastructure\Production\Service\KitchenTicketProductionLinesExpander;
use PHPUnit\Framework\TestCase;

final class KitchenTicketProductionLinesExpanderTest extends TestCase
{
    public function test_set_раскрывается_в_товарные_линии_с_метаданными(): void
    {
        $sets = new ArrayCatalogSetRepository([
            50 => Set::restore(
                id: 50,
                name: 'Комбо',
                slug: 'kombo',
                description: null,
                status: SetStatus::Active,
                lines: [
                    new SetLine(10, 2),
                    new SetLine(11, 1),
                    new SetLine(10, 1), // схлопнется с первой
                ],
            ),
        ]);
        $catalog = new ArrayCatalogItemRepository([
            10 => Product::restore(
                id: 10,
                name: 'Ролл',
                slug: 'roll',
                sku: null,
                status: ProductStatus::Active,
                description: null,
                nutrition: null,
                ingredients: [],
                images: [],
                weight: null,
            ),
            11 => Product::restore(
                id: 11,
                name: 'Суп',
                slug: 'soup',
                sku: null,
                status: ProductStatus::Active,
                description: null,
                nutrition: null,
                ingredients: [],
                images: [],
                weight: null,
            ),
        ]);

        $productTags = new ArrayProductTagRepository([11 => ['hot']]);
        $expander = new KitchenTicketProductionLinesExpander($sets, $catalog, $productTags);
        $lines = $expander->expand(2, [
            [
                'product_id' => 50,
                'name' => 'Комбо',
                'quantity' => 2,
                'is_hot' => false,
                'line_type' => OrderLineType::Set->value,
            ],
            [
                'product_id' => 99,
                'name' => 'Соус',
                'quantity' => 1,
                'is_hot' => false,
                'line_type' => OrderLineType::Regular->value,
            ],
        ]);

        $this->assertCount(3, $lines);

        $this->assertSame(10, $lines[0]->productId());
        $this->assertSame('Ролл', $lines[0]->name());
        $this->assertSame(6, $lines[0]->quantity()); // (2+1)*2
        $this->assertFalse($lines[0]->isHot());
        $this->assertSame(50, $lines[0]->setId());
        $this->assertSame('Комбо', $lines[0]->setName());
        $this->assertSame('set:0:50', $lines[0]->setRef());

        $this->assertSame(11, $lines[1]->productId());
        $this->assertSame(2, $lines[1]->quantity());
        $this->assertTrue($lines[1]->isHot());
        $this->assertSame('set:0:50', $lines[1]->setRef());

        $this->assertSame(99, $lines[2]->productId());
        $this->assertNull($lines[2]->setId());
        $this->assertNull($lines[2]->setRef());

        foreach ($lines as $line) {
            $this->assertSame(KitchenTicketLineStatus::Queued, $line->status());
        }
    }

    public function test_два_одинаковых_сета_дают_разный_set_ref(): void
    {
        $sets = new ArrayCatalogSetRepository([
            50 => Set::restore(
                id: 50,
                name: 'Комбо',
                slug: 'kombo',
                description: null,
                status: SetStatus::Active,
                lines: [new SetLine(10, 1)],
            ),
        ]);
        $catalog = new ArrayCatalogItemRepository([
            10 => Product::restore(
                id: 10,
                name: 'Ролл',
                slug: 'roll',
                sku: null,
                status: ProductStatus::Active,
                description: null,
                nutrition: null,
                ingredients: [],
                images: [],
                weight: null,
            ),
        ]);

        $productTags = new ArrayProductTagRepository([]);
        $lines = (new KitchenTicketProductionLinesExpander($sets, $catalog, $productTags))->expand(2, [
            [
                'product_id' => 50,
                'name' => 'Комбо',
                'quantity' => 1,
                'is_hot' => false,
                'line_type' => OrderLineType::Set->value,
            ],
            [
                'product_id' => 50,
                'name' => 'Комбо',
                'quantity' => 1,
                'is_hot' => false,
                'line_type' => OrderLineType::Set->value,
            ],
        ]);

        $this->assertCount(2, $lines);
        $this->assertSame('set:0:50', $lines[0]->setRef());
        $this->assertSame('set:1:50', $lines[1]->setRef());
    }

    public function test_пустой_composition_не_даёт_линий_сета(): void
    {
        $sets = new ArrayCatalogSetRepository([
            50 => Set::restore(
                id: 50,
                name: 'Пустой',
                slug: 'empty',
                description: null,
                status: SetStatus::Active,
                lines: [],
            ),
        ]);
        $catalog = new ArrayCatalogItemRepository([]);

        $productTags = new ArrayProductTagRepository([]);
        $lines = (new KitchenTicketProductionLinesExpander($sets, $catalog, $productTags))->expand(2, [
            [
                'product_id' => 50,
                'name' => 'Пустой',
                'quantity' => 1,
                'is_hot' => false,
                'line_type' => OrderLineType::Set->value,
            ],
            [
                'product_id' => 7,
                'name' => 'Ролл',
                'quantity' => 1,
                'is_hot' => false,
                'line_type' => OrderLineType::Regular->value,
            ],
        ]);

        $this->assertCount(1, $lines);
        $this->assertSame(7, $lines[0]->productId());
        $this->assertNull($lines[0]->setId());
    }

    public function test_pack_группы_набора_только_когда_все_дети_packed(): void
    {
        $a = KitchenTicketLine::snapshot(10, 'Ролл', 1, false, 50, 'Комбо', 'set:0:50');
        $a->assignId(1);
        $b = KitchenTicketLine::snapshot(11, 'Суп', 1, true, 50, 'Комбо', 'set:0:50');
        $b->assignId(2);
        $ticket = KitchenTicket::queue(1, 2, [$a, $b]);
        $ticket->assignId(9);

        $ticket->markLineStartWork(1, 5, 2);
        $ticket->markLineDone(1, 5, 2);
        $ticket->markLineStartWork(2, 5, 2);
        $ticket->markLineDone(2, 5, 2);

        $ticket->markLinePacked(1, 8);
        $this->assertFalse($ticket->lineById(1)->isPacked() && $ticket->lineById(2)->isPacked());
        $this->assertFalse($ticket->allActiveLinesPacked());

        $ticket->markLinePacked(2, 8);
        $this->assertTrue($ticket->allActiveLinesPacked());
    }
}

/**
 * @internal
 */
final class ArrayCatalogSetRepository implements SetRepository
{
    /** @param  array<int, Set>  $byId */
    public function __construct(private array $byId) {}

    public function findById(int $id): ?Set
    {
        return $this->byId[$id] ?? null;
    }

    public function findBySlug(string $slug): ?Set
    {
        foreach ($this->byId as $set) {
            if ($set->slug() === $slug) {
                return $set;
            }
        }

        return null;
    }

    public function findByIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (isset($this->byId[$id])) {
                $out[] = $this->byId[$id];
            }
        }

        return $out;
    }

    public function listAll(): array
    {
        return array_values($this->byId);
    }

    public function listActive(): array
    {
        return array_values(array_filter(
            $this->byId,
            static fn (Set $set): bool => $set->isActive(),
        ));
    }

    public function save(Set $set): void {}

    public function delete(int $id): void {}
}

/**
 * @internal
 */
final class ArrayCatalogItemRepository implements CatalogItemRepository
{
    /** @param  array<int, Product>  $byId */
    public function __construct(private array $byId) {}

    public function findProductById(int $id): ?Product
    {
        return $this->byId[$id] ?? null;
    }

    public function findActiveProductsByIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (isset($this->byId[$id])) {
                $out[] = $this->byId[$id];
            }
        }

        return $out;
    }

    public function findProductNamesByIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (isset($this->byId[$id])) {
                $out[$id] = $this->byId[$id]->name();
            }
        }

        return $out;
    }

    public function listAllProducts(): array
    {
        return array_values($this->byId);
    }

    public function listProductsPage(int $offset, int $limit, ?string $q = null): array
    {
        return array_slice(array_values($this->byId), $offset, $limit);
    }

    public function countProducts(?string $q = null): int
    {
        return count($this->byId);
    }

    public function save(Product $product): void {}

    public function listItemImages(int $itemId): array
    {
        return [];
    }

    public function findPrimaryImagesByItemIds(array $itemIds): array
    {
        return [];
    }

    public function addItemImage(int $itemId, string $path, ?float $focusX = null, ?float $focusY = null): array
    {
        throw new \RuntimeException('not used');
    }

    public function updateItemImage(
        int $itemId,
        int $imageId,
        ?float $focusX = null,
        ?float $focusY = null,
        ?int $sortOrder = null,
    ): array {
        throw new \RuntimeException('not used');
    }

    public function deleteItemImage(int $itemId, int $imageId): void {}

    public function deleteProduct(int $id): void {}
}

/**
 * @internal
 */
final class ArrayProductTagRepository implements ProductTagRepository
{
    /** @param  array<int, list<string>>  $codesByProductId */
    public function __construct(private array $codesByProductId) {}

    public function findTagIdsByProductId(int $productId): array
    {
        return [];
    }

    public function findTagCodesByProductIds(array $productIds): array
    {
        $out = [];
        foreach ($productIds as $id) {
            if (isset($this->codesByProductId[$id])) {
                $out[$id] = $this->codesByProductId[$id];
            }
        }

        return $out;
    }

    public function findTagRowsByProductIds(array $productIds): array
    {
        $out = [];
        foreach ($this->findTagCodesByProductIds($productIds) as $productId => $codes) {
            $out[$productId] = array_map(
                static fn (string $code, int $index): array => [
                    'id' => $index + 1,
                    'code' => $code,
                    'label' => $code,
                    'color' => '#000000',
                ],
                $codes,
                array_keys($codes),
            );
        }

        return $out;
    }

    public function listProductIdsByTagCode(string $tagCode): array
    {
        $ids = [];
        foreach ($this->codesByProductId as $id => $codes) {
            if (in_array($tagCode, $codes, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function replaceForProduct(int $productId, array $tagIds): void {}
}
