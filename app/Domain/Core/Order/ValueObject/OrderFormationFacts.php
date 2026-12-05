<?php

namespace App\Domain\Core\Order\ValueObject;

/**
 * Входные факты для OrderFormation без хождения в другие контексты.
 * Все признаки товаров выведены из тегов каталога на момент оформления.
 */
final readonly class OrderFormationFacts
{
    /**
     * @param  list<array{product_id: int, name: string, is_hot?: bool}>  $complements
     * @param  list<array{product_id: int, name: string, is_hot?: bool}>  $giftCandidates
     * @param  array{product_id: int, name: string, is_hot?: bool}|null  $gift  выбранный кандидат
     * @param  array<int, int>  $rollsPerUnitByLineId  сколько единиц trigger_tag даёт 1 шт. линии (товар или сет)
     * @param  array<int, int>  $complementSelections  productId → желаемое кол-во комплектного; пусто = максимум
     * @param  array<int, bool>  $isHotByProductId  тег hot по id товара
     */
    public function __construct(
        private array $complements,
        private array $giftCandidates = [],
        private ?array $gift = null,
        private array $rollsPerUnitByLineId = [],
        private array $complementSelections = [],
        private array $isHotByProductId = [],
    ) {}

    public static function empty(): self
    {
        return new self([], [], null, [], [], []);
    }

    /**
     * Сколько штук комплектного положить при праве на $entitledSets (независимо per-SKU).
     * Пустой selection → entitledSets (авто максимум).
     */
    public function complementQuantity(int $productId, int $entitledSets): int
    {
        if ($this->complementSelections === []) {
            return $entitledSets;
        }

        $selected = (int) ($this->complementSelections[$productId] ?? 0);

        return max(0, min($entitledSets, $selected));
    }

    public function isHot(int $productId): bool
    {
        return (bool) ($this->isHotByProductId[$productId] ?? false);
    }

    /**
     * Сколько единиц trigger_tag даёт одна единица линии корзины (regular или set).
     */
    public function rollUnitsPerLineUnit(int $lineProductId): int
    {
        return max(0, (int) ($this->rollsPerUnitByLineId[$lineProductId] ?? 0));
    }

    /**
     * @return list<array{product_id: int, name: string, is_hot?: bool}>
     */
    public function complements(): array
    {
        return $this->complements;
    }

    /**
     * @return list<array{product_id: int, name: string, is_hot?: bool}>
     */
    public function giftCandidates(): array
    {
        return $this->giftCandidates;
    }

    /**
     * @return array{product_id: int, name: string, is_hot?: bool}|null
     */
    public function gift(): ?array
    {
        return $this->gift;
    }
}
