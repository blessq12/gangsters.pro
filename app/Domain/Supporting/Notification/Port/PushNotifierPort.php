<?php

namespace App\Domain\Supporting\Notification\Port;

use App\Domain\Supporting\Notification\NotificationMessage;

interface PushNotifierPort
{
    public function notify(NotificationMessage $message): void;
}
