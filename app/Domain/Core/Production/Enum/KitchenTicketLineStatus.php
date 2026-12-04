<?php

namespace App\Domain\Core\Production\Enum;

enum KitchenTicketLineStatus: string
{
    case Queued = 'queued';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Cancelled = 'cancelled';
}
