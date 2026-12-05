<?php

namespace App\Domain\Supporting\Notification\Port;

/**
 * Шов под SMS клиентам. Реализация — вне этого PR.
 */
interface SmsNotifierPort
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(string $phone, array $payload): void;
}
