<?php

namespace App\Domain\Core\Delivery\Routing\Enum;

enum RouteSheetStatus: string
{
    case Released = 'released';
    case InDelivery = 'in_delivery';
    case Completed = 'completed';
}
