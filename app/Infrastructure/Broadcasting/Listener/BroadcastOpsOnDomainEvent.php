<?php

namespace App\Infrastructure\Broadcasting\Listener;

use App\Application\Notification\Listener\NotifyOnDomainEvent;

/**
 * @deprecated Используй App\Application\Notification\Listener\NotifyOnDomainEvent
 */
class_alias(NotifyOnDomainEvent::class, BroadcastOpsOnDomainEvent::class);
