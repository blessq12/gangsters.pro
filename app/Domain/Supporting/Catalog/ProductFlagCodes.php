<?php

namespace App\Domain\Supporting\Catalog;

/**
 * Коды свойств товара (бывшие system tags). Хранятся колонками на CAT_items.
 */
final class ProductFlagCodes
{
    public const ROLL = 'roll';

    public const HOT = 'hot';

    public const COMPLEMENT = 'complement_pool';

    public const GIFT = 'gift_pool';

    public const ACCOMPANYING = 'accompanying_pool';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::ROLL,
            self::HOT,
            self::COMPLEMENT,
            self::GIFT,
            self::ACCOMPANYING,
        ];
    }

    public static function column(string $code): ?string
    {
        return match (trim($code)) {
            self::ROLL => 'is_roll',
            self::HOT => 'is_hot',
            self::COMPLEMENT => 'is_complement',
            self::GIFT => 'is_gift',
            self::ACCOMPANYING => 'is_accompanying',
            default => null,
        };
    }
}
