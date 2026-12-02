<?php

namespace Tests\Infrastructure\Production;

use App\Domain\Core\Order\Entity\Order;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Enum\OrderStatus;
use App\Domain\Core\Order\ValueObject\OrderClientSnapshot;
use App\Domain\Core\Order\ValueObject\OrderDeliveryInfo;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Enum\ProductStatus;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Menu\Entity\BranchSet;
use App\Domain\Supporting\Menu\Repository\BranchSetRepository;
use App\Domain\Supporting\Menu\ValueObject\BranchSetLine;
use App\Infrastructure\Production\Adapter\CatalogKitchenClassifyAdapter;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Application\Core\Support\InMemoryOrderRepository;

final class CatalogKitchenClassifyAdapterTest extends TestCase
{
    public function test_gift_и_roll_дают_ordinary(): void
    {
        $orders = new InMemoryOrderRepository;
        $order = $this->seedOrder($orders, [
            new OrderLine(10, 'Ролл', 50000, 2, OrderLineType::Regular),
            new OrderLine(20, 'Подарок', 0, 1, OrderLineType::Gift),
        ]);

        $catalog = $this->catalog([
            10 => Product::restore(10, 'Ролл', 'roll', null, ProductStatus::Active, false, true, null, null),
            20 => Product::restore(20, 'Подарок', 'gift', null, ProductStatus::Active, false, false, null, null),
        ]);

        $adapter = new CatalogKitchenClassifyAdapter(
            $orders,
            $catalog,
            $this->emptySets(),
        );

        $drafts = $adapter->expandAndClassify($order->id(), 2);

        $this->assertCount(3, $drafts);
        foreach ($drafts as $draft) {
            $this->assertSame(WorkUnitClass::Ordinary, $draft->class);
        }
    }

    public function test_set_разворачивается_в_компоненты(): void
    {
        $orders = new InMemoryOrderRepository;
        $order = $this->seedOrder($orders, [
            new OrderLine(100, 'Сет', 90000, 1, OrderLineType::Set),
        ]);

        $catalog = $this->catalog([
            1 => Product::restore(1, 'Ролл A', 'a', null, ProductStatus::Active, false, true, null, null),
            2 => Product::restore(2, 'Ролл B', 'b', null, ProductStatus::Active, false, true, null, null),
        ]);

        $sets = new class implements BranchSetRepository
        {
            public function listByBranch(int $branchId): array
            {
                return [];
            }

            public function findAvailableByBranchAndIds(int $branchId, array $ids): array
            {
                return [];
            }

            public function findById(int $branchId, int $id): ?BranchSet
            {
                if ($id !== 100) {
                    return null;
                }

                return new BranchSet(
                    100,
                    $branchId,
                    'Сет',
                    'set',
                    null,
                    true,
                    90000,
                    'active',
                    [
                        new BranchSetLine(1, 2),
                        new BranchSetLine(2, 1),
                    ],
                );
            }

            public function save(
                int $branchId,
                ?int $id,
                string $name,
                string $slug,
                ?string $description,
                bool $isAvailable,
                int $priceKopecks,
                string $status,
                array $lines,
                array $tagIds = [],
            ): BranchSet {
                throw new \LogicException('не нужен');
            }

            public function delete(int $branchId, int $id): void {}

            public function replaceAllForBranch(int $branchId, array $sets): array
            {
                return [];
            }
        };

        $adapter = new CatalogKitchenClassifyAdapter($orders, $catalog, $sets);
        $drafts = $adapter->expandAndClassify($order->id(), 2);

        $this->assertCount(3, $drafts);
        $this->assertSame(1, $drafts[0]->productId);
        $this->assertSame(1, $drafts[1]->productId);
        $this->assertSame(2, $drafts[2]->productId);
    }

    public function test_unknown_regular_блокирует(): void
    {
        $orders = new InMemoryOrderRepository;
        $order = $this->seedOrder($orders, [
            new OrderLine(30, 'Суп', 40000, 1, OrderLineType::Regular),
        ]);

        $catalog = $this->catalog([
            30 => Product::restore(30, 'Суп', 'soup', null, ProductStatus::Active, false, false, null, null),
        ]);

        $adapter = new CatalogKitchenClassifyAdapter($orders, $catalog, $this->emptySets());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('UNKNOWN_CLASS');
        $adapter->expandAndClassify($order->id(), 2);
    }

    /**
     * @param  list<OrderLine>  $lines
     */
    private function seedOrder(InMemoryOrderRepository $orders, array $lines): Order
    {
        $order = Order::restore(
            id: 1,
            source: 'backoffice',
            checkoutId: null,
            partnerCode: null,
            externalOrderId: null,
            status: OrderStatus::Preparing,
            lines: $lines,
            client: new OrderClientSnapshot(1, 'Клиент', '+79990001122'),
            delivery: OrderDeliveryInfo::pickup(0),
            createdAt: new DateTimeImmutable('2026-12-02T10:00:00Z'),
            branchId: 2,
            paymentId: null,
            paymentMethod: 'cash',
            changeFromRubles: null,
        );
        $orders->save($order);

        return $order;
    }

    /**
     * @param  array<int, Product>  $byId
     */
    private function catalog(array $byId): CatalogItemRepository
    {
        return new class($byId) implements CatalogItemRepository
        {
            /** @param  array<int, Product>  $byId */
            public function __construct(private array $byId) {}

            public function findProductById(int $id): ?Product
            {
                return $this->byId[$id] ?? null;
            }

            public function findActiveProductsByIds(array $ids): array
            {
                return [];
            }

            public function findProductNamesByIds(array $ids): array
            {
                return [];
            }

            public function listAllProducts(): array
            {
                return [];
            }

            public function listProductsPage(int $offset, int $limit, ?string $q = null): array
            {
                return [];
            }

            public function countProducts(?string $q = null): int
            {
                return 0;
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
                return ['id' => 1, 'path' => $path, 'sort_order' => 0, 'focus_x' => null, 'focus_y' => null];
            }

            public function updateItemImage(
                int $itemId,
                int $imageId,
                ?float $focusX = null,
                ?float $focusY = null,
                ?int $sortOrder = null,
            ): array {
                return ['id' => $imageId, 'path' => '', 'sort_order' => 0, 'focus_x' => null, 'focus_y' => null];
            }

            public function deleteItemImage(int $itemId, int $imageId): void {}

            public function deleteProduct(int $id): void {}
        };
    }

    private function emptySets(): BranchSetRepository
    {
        return new class implements BranchSetRepository
        {
            public function listByBranch(int $branchId): array
            {
                return [];
            }

            public function findAvailableByBranchAndIds(int $branchId, array $ids): array
            {
                return [];
            }

            public function findById(int $branchId, int $id): ?BranchSet
            {
                return null;
            }

            public function save(
                int $branchId,
                ?int $id,
                string $name,
                string $slug,
                ?string $description,
                bool $isAvailable,
                int $priceKopecks,
                string $status,
                array $lines,
                array $tagIds = [],
            ): BranchSet {
                throw new \LogicException('не нужен');
            }

            public function delete(int $branchId, int $id): void {}

            public function replaceAllForBranch(int $branchId, array $sets): array
            {
                return [];
            }
        };
    }
}
