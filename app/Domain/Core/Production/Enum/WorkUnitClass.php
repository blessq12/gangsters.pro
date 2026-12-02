<?php

namespace App\Domain\Core\Production\Enum;

/** Класс кухонной нагрузки единицы (to-be). */
enum WorkUnitClass: string
{
    case Ordinary = 'ordinary';
    case Hot = 'hot';
}
