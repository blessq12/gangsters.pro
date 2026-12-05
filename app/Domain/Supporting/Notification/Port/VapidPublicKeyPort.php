<?php

namespace App\Domain\Supporting\Notification\Port;

interface VapidPublicKeyPort
{
    public function publicKey(): ?string;
}
