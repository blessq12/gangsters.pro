<?php

namespace App\Domain\Supporting\Analytics\Enum;

enum TicketLineTimingPhase: string
{
    case StartWork = 'start_work';
    case Done = 'done';
    case Packed = 'packed';
}
