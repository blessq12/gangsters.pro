<?php

namespace App\Infrastructure\Broadcasting;

use App\Infrastructure\Notification\Realtime\NotificationBroadcast;

/**
 * @deprecated Используй App\Infrastructure\Notification\Realtime\NotificationBroadcast
 */
class_alias(NotificationBroadcast::class, OpsNotificationBroadcast::class);
