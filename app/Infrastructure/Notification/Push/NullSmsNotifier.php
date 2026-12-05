<?php

namespace App\Infrastructure\Notification\Push;

use App\Domain\Supporting\Notification\Port\SmsNotifierPort;

/** TODO: SMS клиентам — вне этого PR. */
final class NullSmsNotifier implements SmsNotifierPort
{
    public function send(string $phone, array $payload): void
    {
        // no-op
    }
}
