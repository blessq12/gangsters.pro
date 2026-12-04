<?php

namespace App\Application\Staff\DTO;

final readonly class UpdateMyProfileDto
{
    public function __construct(
        public int $employeeId,
        public string $name,
        public ?string $phone,
    ) {}
}
