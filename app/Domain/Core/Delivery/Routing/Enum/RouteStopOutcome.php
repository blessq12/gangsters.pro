<?php

namespace App\Domain\Core\Delivery\Routing\Enum;

enum RouteStopOutcome: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case WrittenOff = 'written_off';
    case Cancelled = 'cancelled';
}
