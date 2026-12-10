<?php

namespace Tests\Application\Support;

use App\Application\Analytics\ComputeOrderSla;
use App\Application\Analytics\SlaPresenter;

final class TestSlaPresenter
{
    public static function empty(): SlaPresenter
    {
        return new SlaPresenter(new ComputeOrderSla(
            transitions: new EmptyOrderTransitionFactRepository,
            orderFulfillmentMinutes: 90,
            ticketCookMinutes: 30,
        ));
    }
}