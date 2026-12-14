<?php

namespace App\Application\Order\DTO;

use DateTimeImmutable;

final class PurgeDeadLegacyOrdersDto
{
    /**
     * @param  list<string>|null  $statusWhitelist
     */
    public function __construct(
        public readonly DateTimeImmutable $before,
        public readonly bool $execute,
        public readonly ?array $statusWhitelist = null,
        public readonly ?int $branchId = null,
        public readonly ?int $limit = null,
    ) {}
}
