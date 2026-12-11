<?php

namespace Tests\Application\Support;

use App\Application\Order\Sla\ComputeOrderSla;
use App\Application\Order\Sla\SlaPresenter;

final class TestSlaPresenter
{
    public static function empty(): SlaPresenter
    {
        return new SlaPresenter(new ComputeOrderSla(
            orderFulfillmentMinutes: 90,
            ticketCookMinutes: 30,
        ));
    }
}
