<?php

namespace App\Infrastructure\Notification\Realtime;

use App\Domain\Supporting\Notification\NotificationMessage;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * Audience → private branch.*.{kind}.
 */
final class RealtimeChannelMap
{
    /**
     * @return list<PrivateChannel>
     */
    public static function privateChannels(NotificationMessage $message): array
    {
        $branchId = $message->branchId;
        if ($branchId < 1) {
            return [];
        }

        $kind = $message->realtimeChannelKind();
        if ($kind === null) {
            return [];
        }

        return [new PrivateChannel("branch.{$branchId}.{$kind}")];
    }

    /**
     * @return list<string>
     */
    public static function channelNames(NotificationMessage $message): array
    {
        return array_map(
            static fn (PrivateChannel $ch): string => $ch->name,
            self::privateChannels($message),
        );
    }
}
