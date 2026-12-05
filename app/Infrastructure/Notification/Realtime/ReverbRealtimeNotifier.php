<?php

namespace App\Infrastructure\Notification\Realtime;

use App\Domain\Supporting\Notification\NotificationMessage;
use App\Domain\Supporting\Notification\Port\RealtimeNotifierPort;

final class ReverbRealtimeNotifier implements RealtimeNotifierPort
{
    public function notify(NotificationMessage $message): void
    {
        event(new NotificationBroadcast($message));
    }
}
