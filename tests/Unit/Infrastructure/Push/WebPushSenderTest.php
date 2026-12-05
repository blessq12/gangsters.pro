<?php

namespace Tests\Unit\Infrastructure\Push;

use App\Infrastructure\Broadcasting\OpsNotificationMessage;
use App\Infrastructure\Push\WebPushSender;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WebPushSenderTest extends TestCase
{
    public function test_silent_no_op_без_исключений(): void
    {
        $sender = new WebPushSender;

        $sender->send(new OpsNotificationMessage(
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
