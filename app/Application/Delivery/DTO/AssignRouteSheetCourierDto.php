<?php

namespace App\Application\Delivery\DTO;

final readonly class AssignRouteSheetCourierDto
{
    public function __construct(
        public int $sheetId,
        public int $courierId,
    ) {}
}
