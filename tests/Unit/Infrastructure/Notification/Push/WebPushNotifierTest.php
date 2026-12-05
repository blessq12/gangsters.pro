<?php

namespace Tests\Unit\Infrastructure\Notification\Push;

use App\Domain\Supporting\Notification\NotificationMessage;
use App\Infrastructure\Notification\Push\WebPushNotifier;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WebPushNotifierTest extends TestCase
{
    public function test_silent_no_op_без_исключений(): void
    {
        $sender = new WebPushNotifier;

        $sender->notify(new NotificationMessage(
            id: 't1',
            context: 'packing',
            type: 'packing.line_packed',
            severity: 'success',
            title: 'Собрано',
            message: 'ok',
            branchId: 1,
            audience: 'administrator',
            silent: true,
            occurredAt: new DateTimeImmutable,
        ));

        $this->assertTrue(true);
    }
}
