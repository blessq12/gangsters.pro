<?php

namespace App\Application\Notification\Event;

use App\Domain\Supporting\Notification\NotificationMessage;

/**
 * Integration: staff WebPush заказан после map NotificationMessage.
 * Delivery — Infrastructure queued listener на QueueName::Push.
 */
final readonly class StaffPushDeliveryRequested
{
    public function __construct(
        public NotificationMessage $notification,
    ) {}
}
