<?php

namespace App\Shared\Queue;

/**
 * Канон имён Laravel queue channels (database driver).
 * Worker: php artisan queue:work database --queue=push,realtime,mail,sms,default
 */
enum QueueName: string
{
    case Push = 'push';
    case Realtime = 'realtime';
    case Mail = 'mail';
    case Sms = 'sms';
    case Default = 'default';
}
