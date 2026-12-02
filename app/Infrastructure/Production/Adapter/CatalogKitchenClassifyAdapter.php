<?php

namespace App\Infrastructure\Production\Adapter;

use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\Repository\OrderRepository;
use App\Domain\Core\Order\ValueObject\OrderLine;
use App\Domain\Core\Production\Enum\WorkUnitClass;
use App\Domain\Core\Production\Port\KitchenClassifyPort;
use App\Domain\Core\Production\ValueObject\WorkUnitDraft;
use App\Domain\Supporting\Catalog\Entity\Product;
use App\Domain\Supporting\Catalog\Repository\CatalogItemRepository;
use App\Domain\Supporting\Menu\Entity\BranchSet;
use App\Domain\Supporting\Menu\Repository\BranchSetRepository;

/**
 * ACL classify (спека 04): Order lines + Catalog/Menu → WorkUnitDraft.
 * OD-CLASS / OD-HOT-DETECT OPEN: неизвестный Regular → UNKNOWN_CLASS (D-UNKNOWN-BLOCK).
 */
final class CatalogKitchenClassifyAdapter implements KitchenClassifyPort
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly CatalogItemRepository $catalog,
        private readonly BranchSetRepository $branchSets,
    ) {}

    public function expandAndClassify(int $orderId, int $branchId): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null) {
            throw new \InvalidArgumentException('Заказ не найден для classify.');
        }

        $drafts = [];
        foreach ($order->productionLines() as $line) {
            $this->expandLine($drafts, $branchId, $line);
        }

        if ($drafts === []) {
            throw new \InvalidArgumentException('EMPTY_EXPANSION: нет единиц для кухни.');
        }

        return $drafts;
    }

    /**
     * @param  list<WorkUnitDraft>  $drafts
     */
    private function expandLine(array &$drafts, int $branchId, OrderLine $line): void
    {
        match ($line->lineType()) {
            OrderLineType::Gift, OrderLineType::Complement => $this->append(
                $drafts,
                $line->productId(),
                $line->name(),
                WorkUnitClass::Ordinary,
                $line->quantity(),
            ),
            OrderLineType::Set => $this->expandSet($drafts, $branchId, $line),
            OrderLineType::Regular => $this->expandRegular($drafts, $line),
        };
    }

    /**
     * @param  list<WorkUnitDraft>  $drafts
     */
    private function expandSet(array &$drafts, int $branchId, OrderLine $line): void
    {
        $set = $this->branchSets->findById($branchId, $line->productId());
        if (! $set instanceof BranchSet || $set->lines() === []) {
            throw new \InvalidArgumentException(
                'SET_COMPOSITION_MISSING: сет #'.$line->productId().' без composition.',
            );
        }

        for ($i = 0; $i < $line->quantity(); $i++) {
            foreach ($set->lines() as $member) {
                $product = $this->catalog->findProductById($member->catalogItemId());
                if (! $product instanceof Product) {
                    throw new \InvalidArgumentException(
                        'UNKNOWN_CLASS: компонент сета #'.$member->catalogItemId().' не найден.',
                    );
                }
                $class = $this->classifyProduct($product);
                $this->append(
                    $drafts,
                    $product->id(),
                    $product->name(),
                    $class,
                    $member->quantity(),
                );
            }
        }
    }

    /**
     * @param  list<WorkUnitDraft>  $drafts
     */
    private function expandRegular(array &$drafts, OrderLine $line): void
    {
        $product = $this->catalog->findProductById($line->productId());
        if (! $product instanceof Product) {
            throw new \InvalidArgumentException(
                'UNKNOWN_CLASS: товар #'.$line->productId().' не найден.',
            );
        }

        $this->append(
            $drafts,
            $product->id(),
            $line->name() !== '' ? $line->name() : $product->name(),
            $this->classifyProduct($product),
            $line->quantity(),
        );
    }

    private function classifyProduct(Product $product): WorkUnitClass
    {
        if ($product->isRoll()) {
            return WorkUnitClass::Ordinary;
        }

        // OD-HOT-DETECT / OD-CLASS OPEN — не угадываем Hot; D-UNKNOWN-BLOCK.
        throw new \InvalidArgumentException(
            'UNKNOWN_CLASS: товар #'.$product->id().' без is_roll и без hot-сигнала.',
        );
    }

    /**
     * @param  list<WorkUnitDraft>  $drafts
     */
    private function append(
        array &$drafts,
        int $productId,
        string $name,
        WorkUnitClass $class,
        int $quantity,
    ): void {
        for ($i = 0; $i < $quantity; $i++) {
            $drafts[] = new WorkUnitDraft($productId, $name, $class);
        }
    }
}
