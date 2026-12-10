<?php

namespace App\Shared\Sla;

use Illuminate\Container\Container;

final class OrderFulfillmentMinutes
{
    public const DEFAULT = 90;

    public static function resolve(): int
    {
        $container = Container::getInstance();
        if (! $container->bound('config')) {
            return self::DEFAULT;
        }

        return (int) config('sla.order_fulfillment_minutes', self::DEFAULT);
    }
}
