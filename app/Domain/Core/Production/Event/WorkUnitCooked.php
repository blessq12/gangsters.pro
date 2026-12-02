<?php

namespace App\Domain\Core\Production\Event;

/** Единица приготовлена (якорь списания по смыслу 00; гранулярность OD-WO). */
final readonly class WorkUnitCooked
{
    public function __construct(
        public int $orderId,
        public string $unitId,
        public int $productId,
    ) {}
}
