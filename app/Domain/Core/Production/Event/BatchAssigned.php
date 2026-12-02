<?php

namespace App\Domain\Core\Production\Event;

/** Батч единиц назначен на станцию готовки (примитив без FAIR/CHUNK). */
final readonly class BatchAssigned
{
    /**
     * @param  list<string>  $unitIds
     */
    public function __construct(
        public int $orderId,
        public int $stationId,
        public string $batchId,
        public array $unitIds,
    ) {}
}
