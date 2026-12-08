<?php

namespace App\Application\Shared;

/**
 * Шина integration/application events (не domain aggregate pull).
 * Infrastructure может подписаться queued listeners — Application не знает про Queue.
 */
interface IntegrationEventPublisher
{
    public function publish(object $event): void;
}
