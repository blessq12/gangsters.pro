<?php

namespace App\Application\Production\Kitchen\DTO;

use App\Domain\Core\Production\ValueObject\WorkUnitDraft;

final readonly class OpenKitchenDto
{
    /**
     * @param  list<WorkUnitDraft>|null  $drafts  если null — берём из KitchenClassifyPort
     */
    public function __construct(
        public int $orderId,
        public int $branchId,
        public ?array $drafts = null,
    ) {}
}
