<?php

namespace App\Application\Notification\Query;

use App\Domain\Supporting\Notification\Port\VapidPublicKeyPort;
use RuntimeException;

final class GetVapidPublicKeyUseCase
{
    public function __construct(
        private readonly VapidPublicKeyPort $vapid,
    ) {}

    public function execute(): string
    {
        $key = $this->vapid->publicKey();
        if ($key === null || $key === '') {
            throw new RuntimeException('VAPID public key не настроен.');
        }

        return $key;
    }
}
