<?php

namespace App\Domain\Supporting\Notification\Port;

/**
 * Шов под Email клиентам. Реализация — вне этого PR.
 */
interface EmailNotifierPort
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(string $email, array $payload): void;
}
