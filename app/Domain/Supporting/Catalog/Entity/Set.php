<?php

namespace App\Domain\Supporting\Catalog\Entity;

use App\Domain\Supporting\Catalog\Enum\SetStatus;
use App\Domain\Supporting\Catalog\ValueObject\SetLine;

/**
 * Справочный набор сети: имя + состав product×qty.
 * Без branchId и без цены (цена — BranchSetOffer в Menu).
 */
final class Set
{
    /**
     * @param  list<SetLine>  $lines
     */
    private function __construct(
        private ?int $id,
        private readonly string $name,
        private readonly string $slug,
        private readonly ?string $description,
        private readonly SetStatus $status,
        private readonly array $lines,
        private readonly bool $isOnVitrine,
    ) {
        if (trim($this->name) === '') {
            throw new \InvalidArgumentException('Название набора обязательно.');
        }
        if (trim($this->slug) === '') {
            throw new \InvalidArgumentException('Slug набора обязателен.');
        }
        foreach ($this->lines as $line) {
            if (! $line instanceof SetLine) {
                throw new \InvalidArgumentException('Ожидался SetLine.');
            }
        }
    }

    /**
     * @param  list<SetLine>  $lines
     */
    public static function create(
        string $name,
        string $slug,
        ?string $description,
        SetStatus $status,
        array $lines,
        bool $isOnVitrine = false,
    ): self {
        return new self(
            id: null,
            name: trim($name),
            slug: trim($slug),
            description: self::normalizeDescription($description),
            status: $status,
            lines: self::collapseLines($lines),
            isOnVitrine: $isOnVitrine,
        );
    }

    /**
     * @param  list<SetLine>  $lines
     */
    public static function restore(
        int $id,
        string $name,
        string $slug,
        ?string $description,
        SetStatus $status,
        array $lines,
        bool $isOnVitrine = false,
    ): self {
        if ($id < 1) {
            throw new \InvalidArgumentException('id набора должен быть положительным.');
        }

        return new self(
            id: $id,
            name: trim($name),
            slug: trim($slug),
            description: self::normalizeDescription($description),
            status: $status,
            lines: self::collapseLines($lines),
            isOnVitrine: $isOnVitrine,
        );
    }

    public function assignId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('id набора уже назначен.');
        }
        if ($id < 1) {
            throw new \InvalidArgumentException('id набора должен быть положительным.');
        }
        $this->id = $id;
    }

    public function id(): int
    {
        if ($this->id === null) {
            throw new \LogicException('Набор ещё не сохранён.');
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

    public function description(): ?string
    {
        return $this->description;
    }

    public function status(): SetStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isOnVitrine(): bool
    {
        return $this->isOnVitrine;
    }

    /**
     * @return list<SetLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    /**
     * @param  list<SetLine>  $lines
     * @return list<SetLine>
     */
    private static function collapseLines(array $lines): array
    {
        /** @var array<string, array{product_id: int, size_code: ?string, quantity: int}> $qty */
        $qty = [];
        foreach ($lines as $line) {
            if (! $line instanceof SetLine) {
                throw new \InvalidArgumentException('Ожидался SetLine.');
            }
            $key = $line->productId().'|'.($line->sizeCode() ?? '');
            if (! isset($qty[$key])) {
                $qty[$key] = [
                    'product_id' => $line->productId(),
                    'size_code' => $line->sizeCode(),
                    'quantity' => 0,
                ];
            }
            $qty[$key]['quantity'] += $line->quantity();
        }

        $out = [];
        foreach ($qty as $row) {
            $out[] = new SetLine($row['product_id'], $row['quantity'], $row['size_code']);
        }

        return $out;
    }

    private static function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }
        $trimmed = trim($description);

        return $trimmed === '' ? null : $trimmed;
    }
}
