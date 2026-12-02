<?php

namespace App\Domain\Core\Production\Enum;

/** Категория станции смены (to-be). */
enum StationCategory: string
{
    case Ordinary = 'ordinary';
    case Hot = 'hot';
    case Cutter = 'cutter';
}
