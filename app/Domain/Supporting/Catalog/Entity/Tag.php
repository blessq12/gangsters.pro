<?php

namespace App\Domain\Supporting\Catalog\Entity;

/**
 * Словарь тегов сети (без branchId). Назначение на entry — в Menu.
 */
final class Tag
{
    private function __construct(
        private ?int $id,
        private readonly string $code,
        private readonly string $label,
        private readonly string $color,
        private readonly bool $isActive,
        private readonly int $sortOrder,
    ) {
        if (trim($this->code) === '') {
            throw new \InvalidArgumentException('code тега обязателен.');
        }
        if (trim($this->label) === '') {
            throw new \InvalidArgumentException('label тега обязателен.');
        }
        if (trim($this->color) === '') {
            throw new \InvalidArgumentException('color тега обязателен.');
        }
        if ($this->sortOrder < 0) {
            throw new \InvalidArgumentException('sort_order не может быть отрицательным.');
        }
    }

    public static function create(
        string $code,
        string $label,
        string $color,
        bool $isActive = true,
        int $sortOrder = 0,
    ): self {
        return new self(
            id: null,
            code: trim($code),
            label: trim($label),
            color: trim($color),
            isActive: $isActive,
            sortOrder: $sortOrder,
        );
    }

    public static function restore(
        int $id,
        string $code,
        string $label,
        string $color,
        bool $isActive,
        int $sortOrder,
    ): self {
        if ($id < 1) {
            throw new \InvalidArgumentException('id тега должен быть положительным.');
        }

        return new self(
            id: $id,
            code: trim($code),
            label: trim($label),
            color: trim($color),
            isActive: $isActive,
            sortOrder: $sortOrder,
        );
    }

    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('id тега уже назначен.');
        }
        if ($id < 1) {
            throw new \InvalidArgumentException('id тега должен быть положительным.');
        }
        $this->id = $id;
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new \LogicException('Тег ещё не сохранён.');
        }

        return $this->id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function color(): string
    {
        return $this->color;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function sortOrder(): int
    {
        return $this->sortOrder;
    }
}
