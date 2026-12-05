<?php

namespace App\Infrastructure\Push;

use App\Domain\Supporting\Notification\NotificationMessage;
use App\Infrastructure\Notification\Push\WebPushNotifier;

/**
 * @deprecated Используй App\Infrastructure\Notification\Push\WebPushNotifier
 */
final class WebPushSender
{
    public function __construct(
        private readonly WebPushNotifier $inner = new WebPushNotifier,
    ) {}

    public function send(NotificationMessage $notification): void
    {
        $this->inner->notify($notification);
    }
}
