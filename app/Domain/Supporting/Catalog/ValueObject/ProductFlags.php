<?php

namespace App\Domain\Supporting\Catalog\ValueObject;

use App\Domain\Supporting\Catalog\ProductFlagCodes;

/**
 * Свойства товара вместо словаря CAT_tags / CAT_product_tags.
 */
final class ProductFlags
{
    public function __construct(
        private readonly bool $isRoll = false,
        private readonly bool $isHot = false,
        private readonly bool $isComplement = false,
        private readonly bool $isGift = false,
        private readonly bool $isAccompanying = false,
        private readonly bool $isOnVitrine = false,
    ) {}

    public static function empty(): self
    {
        return new self;
    }

    public function isRoll(): bool
    {
        return $this->isRoll;
    }

    public function isHot(): bool
    {
        return $this->isHot;
    }

    public function isComplement(): bool
    {
        return $this->isComplement;
    }

    public function isGift(): bool
    {
        return $this->isGift;
    }

    public function isAccompanying(): bool
    {
        return $this->isAccompanying;
    }

    public function isOnVitrine(): bool
    {
        return $this->isOnVitrine;
    }

    /**
     * Коды для снимков заказа / legacy-контрактов (OrderProductTag).
     *
     * @return list<string>
     */
    public function codes(): array
    {
        $codes = [];
        if ($this->isRoll) {
            $codes[] = ProductFlagCodes::ROLL;
        }
        if ($this->isHot) {
            $codes[] = ProductFlagCodes::HOT;
        }
        if ($this->isComplement) {
            $codes[] = ProductFlagCodes::COMPLEMENT;
        }
        if ($this->isGift) {
            $codes[] = ProductFlagCodes::GIFT;
        }
        if ($this->isAccompanying) {
            $codes[] = ProductFlagCodes::ACCOMPANYING;
        }

        return $codes;
    }

    public function hasCode(string $code): bool
    {
        return in_array(trim($code), $this->codes(), true);
    }

    /**
     * @return array{
     *   is_roll: bool,
     *   is_hot: bool,
     *   is_complement: bool,
     *   is_gift: bool,
     *   is_accompanying: bool,
     *   is_on_vitrine: bool
     * }
     */
    public function toArray(): array
    {
        return [
            'is_roll' => $this->isRoll,
            'is_hot' => $this->isHot,
            'is_complement' => $this->isComplement,
            'is_gift' => $this->isGift,
            'is_accompanying' => $this->isAccompanying,
            'is_on_vitrine' => $this->isOnVitrine,
        ];
    }
}
