<?php

namespace App\Infrastructure\Notification\Realtime;

use App\Domain\Supporting\Notification\NotificationMessage;
use App\Domain\Supporting\Notification\Port\RealtimeNotifierPort;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Adapter: NotificationMessage → Reverb broadcast (best-effort).
 */
final class ReverbRealtimeNotifier implements RealtimeNotifierPort
{
    public function notify(NotificationMessage $message): void
    {
        try {
            event(new NotificationBroadcast($message));
        } catch (Throwable $e) {
            Log::warning('ops.realtime.broadcast_failed', [
                'type' => $message->type,
                'branch_id' => $message->branchId,
                'audience' => $message->audience,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
