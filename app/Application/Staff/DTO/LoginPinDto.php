<?php

namespace App\Application\Staff\DTO;

final readonly class LoginPinDto
{
    public function __construct(
        public int $employeeId,
        public string $pin,
    ) {}
}
