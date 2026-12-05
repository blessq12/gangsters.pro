<?php

namespace App\Domain\Supporting\Notification\Port;

use App\Domain\Supporting\Notification\NotificationMessage;

interface RealtimeNotifierPort
{
    public function notify(NotificationMessage $message): void;
}
