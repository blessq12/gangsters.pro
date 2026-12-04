<?php

namespace App\Domain\Supporting\Catalog\Enum;

/**
 * Единица порции в сетке размеров товара (не глобальный справочник S/M/L).
 */
enum ProductSizeUnit: string
{
    case Pcs = 'pcs';
    case G = 'g';
    case Ml = 'ml';
    case L = 'l';
    case Kg = 'kg';
}
