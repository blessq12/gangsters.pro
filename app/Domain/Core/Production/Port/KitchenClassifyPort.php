<?php

namespace App\Domain\Core\Production\Port;

use App\Domain\Core\Production\ValueObject\WorkUnitDraft;

/**
 * Тонкий порт classify (спека 04). Реализация каталога — не цель 08.
 */
interface KitchenClassifyPort
{
    /**
     * @return list<WorkUnitDraft>
     */
    public function expandAndClassify(int $orderId, int $branchId): array;
}
