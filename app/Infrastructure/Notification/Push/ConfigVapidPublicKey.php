<?php

namespace App\Infrastructure\Notification\Push;

use App\Domain\Supporting\Notification\Port\VapidPublicKeyPort;

final class ConfigVapidPublicKey implements VapidPublicKeyPort
{
    public function publicKey(): ?string
    {
        $key = (string) config('webpush.vapid.public_key', '');

        return $key !== '' ? $key : null;
    }
}
