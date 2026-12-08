<?php

namespace App\Application\Client\DTO;

final readonly class SetClientPasswordDto
{
    public function __construct(
        public string $password,
    ) {}
}
