<?php

namespace App\Domain\Core\Production\Event;

/** Все активные единицы Packed — допуск к сборке/выдаче. */
final readonly class AssemblyGateOpened
{
    public function __construct(
        public int $orderId,
    ) {}
}
