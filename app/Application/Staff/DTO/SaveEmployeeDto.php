<?php

namespace App\Application\Staff\DTO;

final readonly class SaveEmployeeDto
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $email,
        public ?string $phone,
        public array $roles,
        public ?string $password,
        public ?bool $isActive,
        public ?int $branchId = null,
        public ?string $pin = null,
        public bool $clearPin = false,
    ) {}
}
