<?php

namespace App\Application\Staff\DTO;

final readonly class SetEmployeePinDto
{
    public function __construct(
        public int $employeeId,
        public string $pin,
        public string $pinConfirmation,
    ) {}
}
