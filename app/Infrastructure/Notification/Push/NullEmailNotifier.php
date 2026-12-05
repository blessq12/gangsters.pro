<?php

namespace App\Infrastructure\Notification\Push;

use App\Domain\Supporting\Notification\Port\EmailNotifierPort;

/** TODO: Email клиентам — вне этого PR. */
final class NullEmailNotifier implements EmailNotifierPort
{
    public function send(string $email, array $payload): void
    {
        // no-op
    }
}
