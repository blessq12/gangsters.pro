<?php

namespace App\Application\Production\Kitchen\DTO;

use App\Domain\Core\Production\ValueObject\WorkUnitDraft;

final readonly class ResyncKitchenDto
{
    /**
     * @param  list<WorkUnitDraft>  $drafts
     */
    public function __construct(
        public int $orderId,
        public array $drafts,
    ) {}
}
