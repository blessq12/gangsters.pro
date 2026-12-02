<?php

namespace App\Domain\Core\Production\Enum;

/** Статус единицы нагрузки кухни (to-be). */
enum WorkUnitStatus: string
{
    case Waiting = 'waiting';
    case Assigned = 'assigned';
    case Cooked = 'cooked';
    case Cutting = 'cutting';
    case Packed = 'packed';
    case Cancelled = 'cancelled';
}
