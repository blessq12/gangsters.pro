<?php

namespace App\Domain\Supporting\Catalog\Entity;

/**
 * Якорь группировки витрины. Без бизнес-правил (не ProductFlags).
 */
final class FilterTag
{
    private function __construct(
        private ?int $id,
        private readonly string $name,
        private readonly bool $isActive,
        private readonly int $sortOrder,
    ) {
        if (trim($this->name) === '') {
            throw new \InvalidArgumentException('Название тега обязательно.');
        }
        if ($this->sortOrder < 0) {
            throw new \InvalidArgumentException('sort_order не может быть отрицательным.');
        }
    }

    public static function create(
        string $name,
        bool $isActive = true,
        int $sortOrder = 0,
    ): self {
        return new self(
            id: null,
            name: trim($name),
            isActive: $isActive,
            sortOrder: $sortOrder,
        );
    }

    public static function restore(
        int $id,
        string $name,
        bool $isActive,
        int $sortOrder = 0,
    ): self {
        if ($id < 1) {
            throw new \InvalidArgumentException('id тега должен быть положительным.');
        }

        return new self(
            id: $id,
            name: trim($name),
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

    public function name(): string
    {
        return $this->name;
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
