<?php

namespace App\Domain\Supporting\Catalog\ValueObject;

use InvalidArgumentException;

/**
 * Пищевая ценность товара справочника Catalog (без цен и меню).
 */
final class Nutrition
{
    private readonly string $basis;

    public function __construct(
        private readonly float $calories,
        private readonly float $proteins,
        private readonly float $fats,
        private readonly float $carbs,
        string $basis = 'per_100g',
    ) {
        if ($this->calories < 0.0 || $this->proteins < 0.0 || $this->fats < 0.0 || $this->carbs < 0.0) {
            throw new InvalidArgumentException('Пищевая ценность не может быть отрицательной.');
        }

        $normalizedBasis = trim($basis);
        if ($normalizedBasis === '') {
            throw new InvalidArgumentException('basis пищевой ценности обязателен.');
        }

        $this->basis = $normalizedBasis;
    }

    public function calories(): float
    {
        return $this->calories;
    }

    public function proteins(): float
    {
        return $this->proteins;
    }

    public function fats(): float
    {
        return $this->fats;
    }

    public function carbs(): float
    {
        return $this->carbs;
    }

    public function basis(): string
    {
        return $this->basis;
    }
}
