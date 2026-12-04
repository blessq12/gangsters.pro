<?php

namespace App\Domain\Core\Order\Enum;

/**
 * Коды тегов товара, которые читает оформление заказа (published language каталога).
 */
enum OrderProductTag: string
{
    case Roll = 'roll';
    case Hot = 'hot';
    case ComplementPool = 'complement_pool';
    case GiftPool = 'gift_pool';
}
