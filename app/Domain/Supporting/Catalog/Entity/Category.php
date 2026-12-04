<?php

namespace App\Domain\Supporting\Catalog\Entity;

/**
 * Справочная категория сети (без branchId, без цены).
 * Только группировка витрины: пулы офферов и флаги кухни — теги товара.
 */
final class Category
{
    private function __construct(
        private ?int $id,
        private readonly string $name,
        private readonly string $slug,
        private readonly bool $isActive,
        private readonly int $sortOrder,
    ) {
        if (trim($this->name) === '') {
            throw new \InvalidArgumentException('Название категории обязательно.');
        }
        if (trim($this->slug) === '') {
            throw new \InvalidArgumentException('Slug категории обязателен.');
        }
        if ($this->sortOrder < 0) {
            throw new \InvalidArgumentException('sort_order не может быть отрицательным.');
        }
    }

    public static function create(
        string $name,
        string $slug,
        bool $isActive = true,
        int $sortOrder = 0,
    ): self {
        return new self(
            id: null,
            name: trim($name),
            slug: trim($slug),
            isActive: $isActive,
            sortOrder: $sortOrder,
        );
    }

    public static function restore(
        int $id,
        string $name,
        string $slug,
        bool $isActive,
        int $sortOrder = 0,
    ): self {
        if ($id < 1) {
            throw new \InvalidArgumentException('id категории должен быть положительным.');
        }

        return new self(
            id: $id,
            name: trim($name),
            slug: trim($slug),
            isActive: $isActive,
            sortOrder: $sortOrder,
        );
    }

    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('id категории уже назначен.');
        }
        if ($id < 1) {
            throw new \InvalidArgumentException('id категории должен быть положительным.');
        }
        $this->id = $id;
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new \LogicException('Категория ещё не сохранена.');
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

    public function slug(): string
    {
        return $this->slug;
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
