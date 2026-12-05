<?php

namespace App\Infrastructure\Broadcasting;

use App\Application\Notification\Mapper\DomainEventToNotificationMapper;

/**
 * @deprecated Используй App\Application\Notification\Mapper\DomainEventToNotificationMapper
 */
class_alias(DomainEventToNotificationMapper::class, DomainEventToOpsNotificationMapper::class);
