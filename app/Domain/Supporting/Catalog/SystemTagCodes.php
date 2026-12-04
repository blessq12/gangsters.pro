<?php

namespace App\Domain\Supporting\Catalog;

/**
 * Системные коды тегов товара: источник истины для корзины, пулов офферов и кухни.
 * Удалять и переименовывать нельзя.
 */
final class SystemTagCodes
{
    /** Ролл: триггер права на комплектные. */
    public const ROLL = 'roll';

    /** Горячий цех (отсутствие = холодный). */
    public const HOT = 'hot';

    /** Кандидаты в комплектные. */
    public const COMPLEMENT_POOL = 'complement_pool';

    /** Кандидаты в подарок. */
    public const GIFT_POOL = 'gift_pool';

    /** Сопутствующие товары (upsell). */
    public const ACCOMPANYING_POOL = 'accompanying_pool';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::definitions());
    }

    public static function isSystem(string $code): bool
    {
        return array_key_exists(trim($code), self::definitions());
    }

    /**
     * @return array<string, array{label: string, color: string, sort_order: int}>
     */
    public static function definitions(): array
    {
        return [
            self::ROLL => ['label' => 'Ролл', 'color' => '#f59e0b', 'sort_order' => 0],
            self::HOT => ['label' => 'Горячее', 'color' => '#ef4444', 'sort_order' => 1],
            self::COMPLEMENT_POOL => ['label' => 'Комплектное', 'color' => '#10b981', 'sort_order' => 2],
            self::GIFT_POOL => ['label' => 'Подарок', 'color' => '#a855f7', 'sort_order' => 3],
            self::ACCOMPANYING_POOL => ['label' => 'Сопутствующее', 'color' => '#3b82f6', 'sort_order' => 4],
        ];
    }
}
