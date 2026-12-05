<?php

namespace App\Infrastructure\Broadcasting;

use App\Domain\Supporting\Notification\NotificationMessage;

/**
 * @deprecated Используй App\Domain\Supporting\Notification\NotificationMessage
 */
class_alias(NotificationMessage::class, OpsNotificationMessage::class);
