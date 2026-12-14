<?php

namespace App\Shared\ValueObject;

use DateTimeImmutable;

/**
 * Write-once JSON phase timestamps (first entry wins).
 *
 * @phpstan-type MarksMap array<string, string>
 */
final class PhaseMarks
{
    /**
     * @param  MarksMap  $marks  phase => DATE_ATOM
     */
    public function __construct(
        private array $marks = [],
    ) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @param  array<string, mixed>|null  $raw
     */
    public static function fromArray(?array $raw): self
    {
        if ($raw === null || $raw === []) {
            return self::empty();
        }

        $marks = [];
        foreach ($raw as $phase => $value) {
            if (! is_string($phase) || trim($phase) === '') {
                continue;
            }
            if (! is_string($value) && ! $value instanceof DateTimeImmutable) {
                continue;
            }
            $at = $value instanceof DateTimeImmutable
                ? $value
                : self::parseAtom($value);
            if ($at === null) {
                continue;
            }
            $marks[trim($phase)] = $at->format(DATE_ATOM);
        }

        return new self($marks);
    }

    public function markOnce(string $phase, ?DateTimeImmutable $at = null): self
    {
        $key = trim($phase);
        if ($key === '' || isset($this->marks[$key])) {
            return $this;
        }

        $stamp = $at ?? new DateTimeImmutable;
        $copy = $this->marks;
        $copy[$key] = $stamp->format(DATE_ATOM);

        return new self($copy);
    }

    public function get(string $phase): ?DateTimeImmutable
    {
        $key = trim($phase);
        if ($key === '' || ! isset($this->marks[$key])) {
            return null;
        }

        return self::parseAtom($this->marks[$key]);
    }

    public function has(string $phase): bool
    {
        $key = trim($phase);

        return $key !== '' && isset($this->marks[$key]);
    }

    /**
     * @return MarksMap
     */
    public function toArray(): array
    {
        return $this->marks;
    }

    private static function parseAtom(string $value): ?DateTimeImmutable
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($trimmed);
        } catch (\Exception) {
            return null;
        }
    }
}
