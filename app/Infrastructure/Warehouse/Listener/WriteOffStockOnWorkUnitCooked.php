<?php

namespace App\Infrastructure\Warehouse\Listener;

use App\Domain\Core\Production\Event\WorkUnitCooked;
use App\Domain\Core\Production\Repository\OrderKitchenViewRepository;
use App\Domain\Supporting\Warehouse\Entity\Ingredient;
use App\Domain\Supporting\Warehouse\Entity\StockLevel;
use App\Domain\Supporting\Warehouse\Entity\StockWriteOff;
use App\Domain\Supporting\Warehouse\Port\ProductRecipeSnapshotPort;
use App\Domain\Supporting\Warehouse\Repository\IngredientRepository;
use App\Domain\Supporting\Warehouse\Repository\StockLevelRepository;
use App\Domain\Supporting\Warehouse\Repository\StockWriteOffRepository;
use App\Infrastructure\Production\Support\KitchenToBeFlag;
use Illuminate\Support\Facades\Log;

/**
 * OD-WO DEFAULT: списание на каждый WorkUnitCooked (qty=1 товара единицы).
 * PARALLEL|INSTEAD. В INSTEAD ticket-completed write-off выключен.
 */
final class WriteOffStockOnWorkUnitCooked
{
    public function __construct(
        private readonly KitchenToBeFlag $flag,
        private readonly OrderKitchenViewRepository $kitchens,
        private readonly ProductRecipeSnapshotPort $recipes,
        private readonly IngredientRepository $ingredients,
        private readonly StockLevelRepository $levels,
        private readonly StockWriteOffRepository $writeOffs,
    ) {}

    public function handle(WorkUnitCooked $event): void
    {
        if (! $this->flag->writeOffOnUnitCooked()) {
            return;
        }

        $view = $this->kitchens->findByOrderId($event->orderId);
        if ($view === null) {
            Log::info('Warehouse to-be write-off skipped: kitchen view missing', [
                'order_id' => $event->orderId,
                'unit_id' => $event->unitId,
            ]);

            return;
        }

        $branchId = $view->branchId();
        $needs = $this->recipes->resolveNeeds($branchId, [
            ['entry_id' => $event->productId, 'quantity' => 1],
        ]);

        /** @var array<int, float> $neededByIngredientId */
        $neededByIngredientId = [];

        foreach ($needs as $need) {
            $ref = trim((string) ($need['ingredient_ref'] ?? ''));
            $qty = (float) ($need['quantity'] ?? 0);
            if ($ref === '' || $qty <= 0) {
                continue;
            }

            $ingredient = $this->resolveIngredient($ref);
            if ($ingredient === null) {
                Log::info('Warehouse to-be write-off skipped: ingredient_ref not found', [
                    'order_id' => $event->orderId,
                    'unit_id' => $event->unitId,
                    'ingredient_ref' => $ref,
                ]);

                continue;
            }

            $ingredientId = $ingredient->id();
            $neededByIngredientId[$ingredientId] = ($neededByIngredientId[$ingredientId] ?? 0.0) + $qty;
        }

        foreach ($neededByIngredientId as $ingredientId => $needed) {
            $this->writeOffAvailable(
                branchId: $branchId,
                ingredientId: $ingredientId,
                needed: $needed,
                orderId: $event->orderId,
                unitId: $event->unitId,
            );
        }
    }

    private function resolveIngredient(string $ingredientRef): ?Ingredient
    {
        if (! ctype_digit($ingredientRef)) {
            return null;
        }

        return $this->ingredients->findById((int) $ingredientRef);
    }

    private function writeOffAvailable(
        int $branchId,
        int $ingredientId,
        float $needed,
        int $orderId,
        string $unitId,
    ): void {
        $current = $this->levels->findByBranchAndIngredient($branchId, $ingredientId);
        $available = $current?->quantity() ?? 0.0;

        if ($available <= 0) {
            Log::info('Warehouse to-be write-off skipped: zero stock', [
                'order_id' => $orderId,
                'unit_id' => $unitId,
                'branch_id' => $branchId,
                'ingredient_id' => $ingredientId,
                'needed' => $needed,
            ]);

            return;
        }

        $quantity = min($available, $needed);
        if ($quantity < $needed) {
            Log::info('Warehouse to-be write-off partial: insufficient stock', [
                'order_id' => $orderId,
                'unit_id' => $unitId,
                'branch_id' => $branchId,
                'ingredient_id' => $ingredientId,
                'needed' => $needed,
                'written_off' => $quantity,
            ]);
        }

        $writeOff = StockWriteOff::record(
            branchId: $branchId,
            ingredientId: $ingredientId,
            quantity: $quantity,
            reason: 'Списание по приготовлению единицы '.$unitId.' заказа #'.$orderId,
            kitchenTicketId: null,
        );
        $this->writeOffs->save($writeOff);

        $this->levels->save(new StockLevel(
            branchId: $branchId,
            ingredientId: $ingredientId,
            quantity: $available - $quantity,
        ));
    }
}
