<?php

return [
    'order_fulfillment_minutes' => (int) env('SLA_ORDER_FULFILLMENT_MINUTES', 90),
    'ticket_cook_minutes' => (int) env('SLA_TICKET_COOK_MINUTES', 30),
    'urgency_red_remaining_minutes' => (int) env('SLA_URGENCY_RED_MINUTES', 10),
];