<?php

namespace App\Application\Staff\DTO;

final readonly class ChangeMyPasswordDto
{
    public function __construct(
        public int $employeeId,
        public string $currentPassword,
        public string $newPassword,
        public string $newPasswordConfirmation,
    ) {}
}
