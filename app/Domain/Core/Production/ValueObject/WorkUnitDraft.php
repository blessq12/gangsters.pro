<?php

namespace App\Domain\Core\Production\ValueObject;

use App\Domain\Core\Production\Enum\WorkUnitClass;

/**
 * Уже классифицированная заготовка единицы (выход ClassifyPort / вход кухни).
 */
final readonly class WorkUnitDraft
{
    public function __construct(
        public int $productId,
        public string $name,
        public WorkUnitClass $class,
    ) {
        if ($this->productId < 1) {
            throw new \InvalidArgumentException('productId должен быть положительным.');
        }

        if (trim($this->name) === '') {
            throw new \InvalidArgumentException('Название единицы обязательно.');
        }
    }
}
